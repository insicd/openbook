<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->cascadeOnDelete();
            $table->string('visibility', 20)->default('private');
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['actor_id', 'name', 'id']);
        });
        Schema::create('collection_posts', function (Blueprint $table): void {
            $table->foreignUuid('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['collection_id', 'post_id']);
            $table->index(['collection_id', 'created_at', 'post_id'], 'collection_posts_order');
        });
        Schema::table('actors', function (Blueprint $table): void {
            $table->string('can_collect', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('actors', fn (Blueprint $table) => $table->dropColumn('can_collect'));
        Schema::dropIfExists('collection_posts');
        Schema::dropIfExists('collections');
    }
};
