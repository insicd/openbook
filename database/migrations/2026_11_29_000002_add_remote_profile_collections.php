<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actor_endpoints', fn (Blueprint $table) => $table->text('featured_collections')->nullable());
        Schema::table('actors', fn (Blueprint $table) => $table->timestamp('featured_collections_fetched_at')->nullable());
        Schema::table('collections', function (Blueprint $table): void {
            $table->string('remote_uri')->nullable()->unique()->after('description');
            $table->timestamp('refreshed_at')->nullable()->after('updated_at');
        });
        Schema::table('collection_actors', function (Blueprint $table): void {
            $table->unsignedSmallInteger('position')->nullable()->after('actor_id');
            $table->index(['collection_id', 'position', 'actor_id'], 'collection_actors_position');
        });
    }

    public function down(): void
    {
        Schema::table('collection_actors', function (Blueprint $table): void {
            $table->dropIndex('collection_actors_position');
            $table->dropColumn('position');
        });
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropUnique(['remote_uri']);
            $table->dropColumn(['remote_uri', 'refreshed_at']);
        });
        Schema::table('actors', fn (Blueprint $table) => $table->dropColumn('featured_collections_fetched_at'));
        Schema::table('actor_endpoints', fn (Blueprint $table) => $table->dropColumn('featured_collections'));
    }
};
