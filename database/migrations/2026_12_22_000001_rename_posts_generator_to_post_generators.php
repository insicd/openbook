<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('posts_generator', 'post_generators');
    }

    public function down(): void
    {
        Schema::rename('post_generators', 'posts_generator');
    }
};
