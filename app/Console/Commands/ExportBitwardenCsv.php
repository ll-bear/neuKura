<?php

namespace App\Console\Commands;

use App\Models\Credential;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportBitwardenCsv extends Command
{
    /**
     * php artisan credentials:export-bitwarden --user=1
     * php artisan credentials:export-bitwarden --user=1 --since=2026-08-08
     */
    protected $signature = 'credentials:export-bitwarden
        {--user= : 対象ユーザーID}
        {--since= : この日付以降に作成または更新された認証情報のみ書き出す(例: 2026-08-08)}
        {--path= : 出力先ファイルパス(省略時は storage/app/exports/ 配下)}';

    protected $description = 'neuKuraの認証情報をBitwarden(csv)形式で書き出す(平文パスワードを含むため取り扱い注意)';

    public function handle(): int
    {
        $userId = $this->option('user');
        if (! $userId) {
            $this->error('--user=ID を指定してください(例: --user=1)');
            return self::FAILURE;
        }

        $query = Credential::with('bookmark')
            ->where('user_id', $userId)
            ->orderBy('id');

        if ($since = $this->option('since')) {
            $query->where(function ($q) use ($since) {
                $q->where('created_at', '>=', $since)
                  ->orWhere('updated_at', '>=', $since);
            });
        }

        $credentials = $query->get();

        if ($credentials->isEmpty()) {
            $this->warn('対象の認証情報がありません。ファイルは作成しませんでした。');
            return self::SUCCESS;
        }

        $path = $this->option('path')
            ?: storage_path('app/exports/bitwarden_import_' . date('Ymd_His') . '.csv');

        // publicに公開されないstorage配下に、所有者のみ読み書き可能な権限で作成する
        File::ensureDirectoryExists(dirname($path), 0700);

        $handle = fopen($path, 'w');
        if (! $handle) {
            $this->error("ファイルを作成できませんでした: {$path}");
            return self::FAILURE;
        }
        chmod($path, 0600);

        // Bitwarden(csv)の個人保管庫用ヘッダー。列名は大文字小文字を含め完全一致が必要
        $header = [
            'folder', 'favorite', 'type', 'name', 'notes', 'fields',
            'reprompt', 'login_uri', 'login_username', 'login_password', 'login_totp',
        ];
        $this->writeRow($handle, $header);

        foreach ($credentials as $credential) {
            $bookmark = $credential->bookmark;

            $this->writeRow($handle, [
                '',                                                        // folder
                '',                                                        // favorite
                'login',                                                   // type
                $credential->label ?: ($bookmark->title ?: $bookmark->url), // name
                $credential->notes ?? '',                                  // notes
                '',                                                        // fields
                0,                                                         // reprompt
                $bookmark->url ?? '',                                      // login_uri
                $credential->username,                                     // login_username
                $credential->password_encrypted,                           // login_password(encryptedキャストで復号済み)
                '',                                                        // login_totp(neuKuraには保存していない)
            ]);
        }

        fclose($handle);

        $this->info("完了: {$credentials->count()}件を書き出しました");
        $this->line("  出力先: {$path}");
        $this->newLine();
        $this->warn('このファイルには平文のパスワードが含まれています。');
        $this->warn('ダウンロードしてBitwardenへの取り込みが終わったら、サーバー上のファイルを必ず削除してください。');

        return self::SUCCESS;
    }

    private function writeRow($handle, array $row): void
    {
        // PHP 8.4以降の非推奨警告を避けるため、区切り・囲み・エスケープを明示する
        fputcsv($handle, $row, ',', '"', '\\');
    }
}
