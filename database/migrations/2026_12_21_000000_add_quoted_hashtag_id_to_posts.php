<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignUuid('quoted_hashtag_id')->nullable()->index()
                ->constrained('hashtags')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropForeign(['quoted_hashtag_id']);
            $table->dropIndex(['quoted_hashtag_id']);
            $table->dropColumn('quoted_hashtag_id');
        });
    }
};
