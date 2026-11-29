<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('collections')->whereNotNull('remote_uri')->whereNotNull('refreshed_at')
            ->update(['refreshed_at' => null]);
    }

    public function down(): void
    {
        // Expired remote snapshots are rebuilt on demand.
    }
};
