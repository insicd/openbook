<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follows', function (Blueprint $table): void {
            $table->index(['following_id', 'status', 'accepted_at', 'follower_id'], 'follows_followers_page_idx');
            // Using the follow ID as the tie-breaker keeps this index from competing
            // with the covering (follower_id, status, following_id) CSV export index.
            $table->index(['follower_id', 'status', 'accepted_at', 'id'], 'follows_following_page_idx');
            $table->dropIndex(['following_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('follows', function (Blueprint $table): void {
            $table->index(['following_id', 'status']);
            $table->dropIndex('follows_followers_page_idx');
            $table->dropIndex('follows_following_page_idx');
        });
    }
};
