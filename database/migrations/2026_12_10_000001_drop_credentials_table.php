<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('credentials');
    }

    public function down(): void
    {
        // データは戻らないため、復元は行わない
    }
};