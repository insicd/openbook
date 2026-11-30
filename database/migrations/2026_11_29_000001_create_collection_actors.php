<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_actors', function (Blueprint $table): void {
            $table->foreignUuid('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->constrained('actors')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['collection_id', 'actor_id']);
            $table->index(['collection_id', 'created_at', 'actor_id'], 'collection_actors_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_actors');
    }
};
