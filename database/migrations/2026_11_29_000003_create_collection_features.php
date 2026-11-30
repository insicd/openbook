<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_features', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('collection_id')->nullable()->constrained('collections')->cascadeOnDelete();
            $table->foreignUuid('curator_id')->constrained('actors')->cascadeOnDelete();
            $table->foreignUuid('target_id')->constrained('actors')->cascadeOnDelete();
            $table->string('request_uri', 512)->unique();
            $table->string('collection_uri', 512);
            $table->string('collection_name', 255);
            $table->string('state', 16);
            $table->string('authorization_uri', 512)->nullable()->index();
            $table->timestamps();
            $table->unique(['collection_id', 'target_id']);
            $table->index(['target_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_features');
    }
};
