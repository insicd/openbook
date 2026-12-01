<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actor_endpoints', fn (Blueprint $table) => $table->boolean('declares_feature_policy')->nullable());
    }

    public function down(): void
    {
        Schema::table('actor_endpoints', fn (Blueprint $table) => $table->dropColumn('declares_feature_policy'));
    }
};
