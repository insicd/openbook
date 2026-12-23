<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_authorizations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requester_id')->constrained('actors')->cascadeOnDelete();
            $table->char('request_hash', 64)->unique();
            $table->text('request_uri');
            $table->text('quote_uri');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['post_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_authorizations');
    }
};
