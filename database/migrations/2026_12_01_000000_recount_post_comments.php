<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $total = "(select count(*) from comments where comments.post_id = posts.id and comments.status = 'published')";

        DB::table('posts')->select('id')->chunkById(500, function ($posts) use ($total): void {
            DB::table('posts')->whereIn('id', $posts->pluck('id'))
                ->whereRaw('comments_count <> '.$total)
                ->update(['comments_count' => DB::raw($total)]);
        });
    }

    public function down(): void
    {
        // Corrected totals are valid data on either version.
    }
};
