<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actor_blocks', function (Blueprint $table) {
            $table->foreignUuid('blocker_id')->constrained('actors')->cascadeOnDelete();
            $table->foreignUuid('blocked_id')->constrained('actors')->cascadeOnDelete();
            $table->text('activity_uri');
            $table->timestamps();

            $table->primary(['blocker_id', 'blocked_id']);
            $table->index(['blocked_id', 'blocker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actor_blocks');
    }
};
