<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->index(['visibility', 'status', 'end_at', 'start_at'], 'events_end_start_idx');
            $table->index(['start_at', 'id'], 'events_archive_order_idx');
            $table->dropIndex('events_archive_idx');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->index(['visibility', 'status', 'end_at'], 'events_archive_idx');
            $table->dropIndex('events_archive_order_idx');
            $table->dropIndex('events_end_start_idx');
        });
    }
};
