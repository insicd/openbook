<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['software', 'platform', 'version'];

    public function up(): void
    {
        Schema::table('posts_generator', fn (Blueprint $table) => $table->dropIndex(self::COLUMNS));
    }

    public function down(): void
    {
        Schema::table('posts_generator', fn (Blueprint $table) => $table->index(self::COLUMNS));
    }
};
