<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Batch by conversation so both participants are processed together.
        DB::table('conversation_reads')->select('conversation_id')->distinct()
            ->chunkById(250, function ($batch): void {
                $outgoing = DB::table('conversation_reads as r')
                    ->join('posts as p', 'p.id', '=', 'r.last_read_message_id')
                    ->join('actors as a', 'a.id', '=', 'p.actor_id')
                    ->whereIn('r.conversation_id', $batch->pluck('conversation_id'))
                    ->whereColumn('p.conversation_id', 'r.conversation_id')
                    ->whereColumn('a.user_id', 'r.user_id')
                    ->get(['r.*', 'p.actor_id']);

                foreach ($outgoing as $read) {
                    $incoming = DB::table('posts')->where('conversation_id', $read->conversation_id)
                        ->where('visibility', 'direct')->where('status', 'published')
                        ->where('actor_id', '!=', $read->actor_id)
                        ->where(function ($query) use ($read): void {
                            $query->where('created_at', '<', $read->last_read_at)
                                ->orWhere(fn ($tie) => $tie->where('created_at', $read->last_read_at)
                                    ->where('id', '<', $read->last_read_message_id));
                        })
                        ->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'created_at']);

                    // A concurrent confirmation must never move backwards.
                    DB::table('conversation_reads')->where('conversation_id', $read->conversation_id)
                        ->where('user_id', $read->user_id)->where('last_read_message_id', $read->last_read_message_id)
                        ->update(['last_read_message_id' => $incoming?->id, 'last_read_at' => $incoming?->created_at]);
                }
            }, 'conversation_id');
    }

    public function down(): void
    {
        // Older versions accept incoming positions. Discarded outgoing markers cannot be reconstructed.
    }
};
