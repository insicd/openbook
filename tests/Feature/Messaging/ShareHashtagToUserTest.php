<?php

namespace Tests\Feature\Messaging;

use App\Application\Services\ConversationResolver;
use App\Domain\Posts\Hashtag;
use App\Federation\Serialization\NoteSerializer;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class ShareHashtagToUserTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    public function test_a_private_hashtag_share_renders_in_the_thread_feed_and_preview_without_indexing_or_following(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        $chat = app(ConversationResolver::class)->findOrCreate($alice->actor, $bob->actor);
        $tag = Hashtag::query()->create(['name' => 'fotografia']);
        $url = route('hashtags.show', $tag->name);

        $this->actingAs($alice)->postJson(route('messages.store', $chat), ['quoted_hashtag_id' => $tag->id])
            ->assertCreated()->assertJsonPath('message.quote_html', fn ($html) => str_contains($html, $url));

        $message = $chat->messages()->sole();
        $this->assertSame('', $message->body);
        $this->assertSame($tag->id, $message->quoted_hashtag_id);
        $this->assertFalse($tag->posts()->exists());
        $this->assertFalse($tag->followers()->exists());
        $this->actingAs($bob)->get(route('messages.index'))->assertOk()->assertSee('#fotografia');
        $this->get(route('messages.show', $chat))->assertOk()->assertSee($url)->assertSee('#fotografia');
        $this->getJson(route('messages.feed', $chat))->assertOk()
            ->assertJsonPath('messages.0.quote_html', fn ($html) => str_contains($html, $url));

        $tag->delete();
        $this->assertNull($message->fresh()->quoted_hashtag_id);
        $this->get(route('messages.show', $chat))->assertOk()->assertDontSee($url)
            ->assertSee(__('openbook.messages.share_unavailable'));
    }

    public function test_invalid_and_multiple_shares_never_send_the_text_alone(): void
    {
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        $chat = app(ConversationResolver::class)->findOrCreate($alice->actor, $bob->actor);
        $tag = Hashtag::query()->create(['name' => 'fotografia']);
        $url = route('messages.store', $chat);

        $this->actingAs($alice)->postJson($url, ['body' => 'Ciao', 'quoted_hashtag_id' => Str::uuid()->toString()])
            ->assertUnprocessable()->assertJsonValidationErrors('quoted_hashtag_id');
        $this->postJson($url, ['body' => 'Ciao', 'quoted_hashtag_id' => $tag->id, 'quoted_actor_id' => $bob->actor->id])
            ->assertUnprocessable();
        $this->assertDatabaseCount('hashtags', 1);
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('notifications', 0);

        $this->postJson($url, ['body' => 'Guarda #fotografia'])->assertCreated()->assertJsonPath('message.quote_html', '');
        $this->assertNull($chat->messages()->sole()->quoted_hashtag_id);
    }

    public function test_remote_recipient_gets_a_readable_link(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $remote = $this->createRemoteActor('bob');
        $chat = app(ConversationResolver::class)->findOrCreate($alice->actor, $remote);
        $tag = Hashtag::query()->create(['name' => 'fotografia']);
        $this->actingAs($alice)->postJson(route('messages.store', $chat), [
            'body' => 'Guarda qui', 'quoted_hashtag_id' => $tag->id,
        ])->assertCreated();
        $url = route('hashtags.show', $tag->name);
        Queue::assertPushed(DeliverActivityJob::class, function (DeliverActivityJob $job) use ($url) {
            $note = $job->activity['object'];
            $this->assertContains(NoteSerializer::HASHTAG_CONTEXT, $note['@context']);
            $this->assertSame([['type' => 'Hashtag', 'href' => $url, 'name' => '#fotografia']], $note['attachment']);
            $this->assertSame(['Mention'], array_column($note['tag'], 'type'));

            return str_contains($note['content'], $url);
        });
    }
}
