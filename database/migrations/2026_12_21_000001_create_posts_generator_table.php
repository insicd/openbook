<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts_generator', function (Blueprint $table) {
            $table->uuid('post_id')->primary();
            $table->string('software', 64)->nullable();
            $table->string('platform', 32)->nullable();
            $table->string('version', 32)->nullable();

            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
            $table->index(['software', 'platform', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts_generator');
    }
};
