<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_posts', function (Blueprint $table): void {
            $table->unsignedInteger('position')->nullable()->after('post_id');
            $table->index(['collection_id', 'position', 'post_id'], 'collection_posts_position');
        });
    }

    public function down(): void
    {
        Schema::table('collection_posts', function (Blueprint $table): void {
            $table->dropIndex('collection_posts_position');
            $table->dropColumn('position');
        });
    }
};
