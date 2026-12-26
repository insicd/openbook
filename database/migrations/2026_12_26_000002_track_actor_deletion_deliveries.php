<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actors', function (Blueprint $table) {
            $table->enum('status', ['active', 'suspended', 'blocked', 'deleted', 'pending_delete'])->default('active')->change();
            $table->index(['status', 'deleted_at']);
        });
        Schema::create('actor_deletion_deliveries', function (Blueprint $table) {
            $table->foreignUuid('actor_id')->constrained('actors')->cascadeOnDelete();
            $table->char('digest', 64);
            $table->primary(['actor_id', 'digest']);
        });
    }

    public function down(): void
    {
        if (DB::table('actors')->where('status', 'pending_delete')->exists()) {
            throw new LogicException('Finish pending actor deletions before rollback.');
        }
        Schema::dropIfExists('actor_deletion_deliveries');
        Schema::table('actors', function (Blueprint $table) {
            $table->dropIndex(['status', 'deleted_at']);
            $table->enum('status', ['active', 'suspended', 'blocked', 'deleted'])->default('active')->change();
        });
    }
};
