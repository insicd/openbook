<?php

namespace Tests\Feature\Federation;

use App\Application\Services\MessageComposer;
use App\Domain\Accounts\User;
use App\Domain\Events\Event;
use App\Domain\Moderation\DomainBlock;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxActivityProcessor;
use App\Federation\Inbox\InboxItem;
use App\Federation\Serialization\NoteSerializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class DirectMessageObjectLinkTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $recipient;

    private Actor $sender;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        $this->recipient = $this->createFullAccount('recipient');
        $this->sender = $this->createRemoteActor('sender');
    }

    private function link(string $uri): array
    {
        return ['type' => 'Link', 'href' => $uri, 'mediaType' => 'application/activity+json'];
    }

    private function receive(string $uri, array $overrides = [], string $type = 'Create', string $expected = InboxItem::STATUS_PROCESSED): ?Post
    {
        $id = $overrides['id'] ?? $this->sender->uri.'/statuses/'.fake()->uuid();
        $note = array_replace([
            'id' => $id, 'type' => 'Note', 'attributedTo' => $this->sender->uri,
            'to' => [$this->recipient->actor->uri], 'published' => now()->toAtomString(),
            'content' => '<p>Guarda</p><p><a href="'.$uri.'">'.$uri.'</a></p>',
            'tag' => [$this->link($uri)],
        ], $overrides);
        $activity = [
            'id' => $id.'/'.fake()->uuid(), 'type' => $type, 'actor' => $this->sender->uri,
            'to' => $note['to'], 'object' => $note,
        ];
        $item = InboxItem::create([
            'is_shared' => false, 'remote_activity_uri' => $activity['id'], 'activity_type' => $type,
            'actor_uri' => $this->sender->uri, 'payload' => json_encode($activity, JSON_THROW_ON_ERROR),
            'signature_valid' => true, 'status' => InboxItem::STATUS_PENDING, 'received_at' => now(),
        ]);
        $this->assertSame($expected, app(InboxActivityProcessor::class)->process($item));

        $query = Post::where('uri', $id);

        return $expected === InboxItem::STATUS_IGNORED ? $query->first() : $query->sole();
    }

    public function test_private_delivery_respects_the_local_policy_before_resolving_shares(): void
    {
        $this->recipient->settings->update(['direct_message_policy' => 'nobody']);
        $uri = 'https://other.example/tag/foto';
        $share = ['tag' => [], 'attachment' => ['type' => 'Hashtag', 'name' => '#foto', 'href' => $uri]];
        $this->assertNull($this->receive($uri, $share, expected: InboxItem::STATUS_IGNORED));
        $this->assertNull($this->receive($uri, ['tag' => [], 'quoteUrl' => $uri], expected: InboxItem::STATUS_IGNORED));
        $this->assertNull($this->receive('', ['to' => [], 'content' => 'Private',
            'tag' => [['type' => 'Mention', 'href' => $this->recipient->actor->uri]]], expected: InboxItem::STATUS_IGNORED));

        $this->recipient->settings->update(['direct_message_policy' => 'followers']);
        $follow = Follow::create(['follower_id' => $this->sender->id, 'following_id' => $this->recipient->actor->id,
            'status' => 'pending', 'requested_at' => now()]);
        $this->assertNull($this->receive($uri, $share, expected: InboxItem::STATUS_IGNORED));
        foreach (['posts', 'conversations', 'notifications', 'hashtags'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Http::assertNothingSent();

        $follow->update(['status' => 'accepted', 'accepted_at' => now()]);
        $message = $this->receive($uri, $share);
        $this->assertSame('foto', $message->quotedHashtag->name);
        $this->recipient->settings->update(['direct_message_policy' => 'nobody']);
        $unchanged = $this->receive('', ['id' => $message->uri, 'content' => 'Changed', 'tag' => []],
            'Update', InboxItem::STATUS_IGNORED);
        $this->assertSame('Guarda', $unchanged->body);
        $this->assertSame('foto', $unchanged->quotedHashtag->name);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_replacing_an_attachment_with_an_unresolved_quote_keeps_only_the_new_link(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $post = Post::create(['actor_id' => $this->recipient->actor->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $uri = NoteSerializer::postUri($post);
        $message = $this->receive($uri, ['tag' => [], 'attachment' => $this->link($uri)]);
        $revision = ['id' => $message->uri, 'tag' => []];
        $same = $this->receive($uri, $revision + ['quoteUrl' => $uri], 'Update');
        $this->assertSame($post->id, $same->quoted_post_id);
        $this->assertSame('Guarda', $same->body);

        $replacement = Post::create(['actor_id' => $this->recipient->actor->id, 'body' => 'Replacement',
            'visibility' => 'public', 'status' => 'published', 'published_at' => now()]);
        $local = NoteSerializer::postUri($replacement);
        $changed = $this->receive($local, $revision + ['quoteUrl' => $local], 'Update');
        $this->assertSame($replacement->id, $changed->quoted_post_id);
        Http::assertNothingSent();

        $other = $this->sender->uri.'/statuses/unavailable';
        $changed = $this->receive($other, $revision + ['quoteUrl' => $other], 'Update');
        $this->assertNull($changed->quoted_post_id);
        $this->assertStringContainsString($other, $changed->body);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_reply_to_a_different_recipient_is_private_to_the_new_pair(): void
    {
        $original = $this->recipient;
        $first = $this->receive('', ['content' => '<p>First</p>', 'tag' => []]);
        $this->recipient = $this->createFullAccount('second');
        $reply = $this->receive('', [
            'inReplyTo' => $first->uri, 'content' => '<p>Second only</p>',
            'tag' => [['type' => 'Mention', 'href' => $original->actor->uri]],
        ]);

        $this->assertNotSame($first->conversation_id, $reply->conversation_id);
        $this->assertSame($first->id, Notification::where('recipient_id', $original->id)->sole()->notifiable_id);
        $this->assertSame($reply->id, Notification::where('recipient_id', $this->recipient->id)->sole()->notifiable_id);
        $this->assertSame([$this->recipient->actor->id], $reply->mentions->pluck('actor_id')->all());
        // Older imports may still have a mention for someone outside the conversation.
        $reply->mentions()->create(['actor_id' => $original->actor->id]);
        $this->actingAs($original)->get(route('posts.show', $reply))->assertNotFound();
        $this->configurePassportKeys();
        $this->withToken('test-token');
        Passport::actingAs($original, ['api'], 'rest');
        $this->getJson('/rest/v1/conversations/'.$first->conversation_id.'/messages')->assertOk()
            ->assertJsonCount(1)->assertDontSee('Second only');
        $this->getJson('/rest/v1/conversations/'.$reply->conversation_id)->assertNotFound();
        Passport::actingAs($this->recipient, ['api'], 'rest');
        $this->getJson('/rest/v1/conversations/'.$reply->conversation_id.'/messages')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.messageContent', 'Second only');
    }

    public function test_an_update_cannot_retarget_an_existing_message(): void
    {
        $message = $this->receive('', ['tag' => [], 'content' => '<p>Original</p>']);
        $this->recipient = $this->createFullAccount('second');
        $unchanged = $this->receive('', [
            'id' => $message->uri, 'content' => '<p>Other recipient</p>', 'tag' => [],
        ], 'Update', InboxItem::STATUS_IGNORED);

        $this->assertSame('Original', $unchanged->body);
        $this->assertSame($message->conversation_id, $unchanged->conversation_id);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_an_update_cannot_make_a_private_message_public(): void
    {
        $message = $this->receive('', ['tag' => [], 'content' => '<p>Private</p>']);
        $unchanged = $this->receive('', [
            'id' => $message->uri, 'content' => '<p>Updated</p>', 'tag' => [],
            'to' => [NoteSerializer::PUBLIC_STREAM], 'cc' => [$this->recipient->actor->uri],
        ], 'Update', InboxItem::STATUS_IGNORED);

        $this->assertSame('Private', $unchanged->body);
        $this->assertTrue($unchanged->isDirectMessage());
        $this->get(route('posts.show', $message))->assertNotFound();
    }

    public function test_only_accepted_revisions_replace_an_attachment_even_within_one_second(): void
    {
        $this->freezeSecond();
        $base = ['content' => '<p>Same text</p>', 'tag' => []];
        $first = $this->receive('', $base);
        $base['id'] = $first->uri;
        $tag = fn (string $name) => ['type' => 'Hashtag', 'name' => '#'.$name, 'href' => 'https://other.example/tag/'.$name];
        foreach (['uno', 'due'] as $name) {
            $updated = $this->receive('', $base + ['updated' => now()->toAtomString(), 'attachment' => $tag($name)], 'Update');
            $this->assertSame($name, $updated->quotedHashtag->name);
        }
        $stale = $this->receive('', $base + ['updated' => now()->subMinute()->toAtomString(), 'attachment' => $tag('old')],
            'Update', InboxItem::STATUS_IGNORED);
        $this->assertSame('due', $stale->quotedHashtag->name);
        $this->assertDatabaseMissing('hashtags', ['name' => 'old']);
        $this->assertNull($this->receive('', $base, 'Update')->quoted_hashtag_id);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_each_share_round_trips_with_and_without_message_text(): void
    {
        Http::fake();
        $author = $this->createFullAccount('carol')->actor;
        $post = Post::create(['actor_id' => $author->id, 'body' => 'Originale', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $event = Event::create(['actor_id' => $author->id, 'uri' => 'https://openbook.test/eventi/1',
            'name' => 'Mostra', 'status' => 'scheduled', 'visibility' => 'public', 'start_at' => now()->addDay()]);
        $tag = Hashtag::create(['name' => 'fotografia']);

        foreach ([
            'quoted_actor_id' => $author->id,
            'quoted_post_id' => $post->id,
            'quoted_event_id' => $event->id,
            'quoted_hashtag_id' => $tag->id,
        ] as $field => $id) {
            foreach (['', 'Guarda qui'] as $body) {
                $message = app(MessageComposer::class)->send($this->recipient->actor, $this->sender, $body, shareIds: [$field => $id]);
                $note = NoteSerializer::forPost($message);
                $this->assertSame([$this->sender->uri], $note['to']);
                $this->assertSame(['Mention'], array_column($note['tag'], 'type'));
                $this->assertCount(1, $note['attachment']);
                $link = $note['attachment'][0];
                $url = $link['type'] === 'Hashtag' ? $link['href'] : $link['name'];
                $this->assertStringContainsString('href="'.$url.'"', $note['content']);

                // Simulate the peer sending the same content back in its own envelope.
                $received = $this->receive($url, [
                    'content' => $note['content'], 'attachment' => $note['attachment'],
                    'quoteUrl' => $note['quoteUrl'] ?? null, 'tag' => [],
                ]);
                $this->assertSame($id, $received->$field, $field);
                $this->assertSame($body, $received->body);
                $notification = Notification::where('notifiable_id', $received->id)->sole();
                $this->assertSame(Notification::TYPE_CONTENT_SHARED, $notification->type);
                $this->assertSame($this->sender->id, $notification->actor_id);
            }
        }
        Http::assertNothingSent();
    }

    public function test_hashtag_attachment_is_resolved_locally_before_notifying_once(): void
    {
        Http::fake();
        $uri = 'https://other.example/tag/fotografia';
        $seen = [];
        Notification::creating(function (Notification $notification) use (&$seen) {
            $seen[] = $notification->notifiable->quotedHashtag?->name;
        });
        $message = $this->receive($uri, [
            'tag' => [],
            'attachment' => ['type' => 'Hashtag', 'name' => '#Fotografia', 'href' => $uri],
        ]);
        $this->assertSame('Guarda', $message->body);
        $this->assertSame('fotografia', $message->quotedHashtag->name);
        $notification = Notification::sole();
        $this->assertSame(Notification::TYPE_CONTENT_SHARED, $notification->type);
        $notification->forceFill(['read_at' => now()])->save();

        $this->assertSame(InboxItem::STATUS_PROCESSED, app(InboxActivityProcessor::class)->process(InboxItem::sole()));
        $this->assertNotNull($notification->refresh()->read_at);
        $this->assertSame(['fotografia'], $seen);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('hashtags', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('post_hashtags', 0);
        $this->assertDatabaseCount('hashtag_follows', 0);
        Http::assertNothingSent();
    }

    public function test_removing_an_attachment_clears_the_card_without_reopening_the_notification(): void
    {
        $uri = 'https://other.example/tag/foto';
        $message = $this->receive($uri, [
            'tag' => [],
            'attachment' => ['type' => 'Hashtag', 'name' => '#foto', 'href' => $uri],
        ]);
        $this->assertNotNull($message->quoted_hashtag_id);
        Notification::sole()->forceFill(['read_at' => now()])->save();

        $this->travel(1)->second();
        $updated = $this->receive($uri, [
            'id' => $message->uri, 'updated' => now()->toAtomString(),
            'content' => '<p>Correzione</p>', 'tag' => [],
        ], 'Update');

        $this->assertSame('Correzione', $updated->body);
        $this->assertNull($updated->quoted_hashtag_id);
        $this->assertNotNull(Notification::sole()->read_at);
    }

    public function test_accent_insensitive_lookup_does_not_replace_a_hashtag_with_another_one(): void
    {
        Hashtag::create(['name' => 'café']);
        // Simulate the default MySQL collation for this lookup on the SQLite test connection.
        DB::connection()->getPdo()->sqliteCreateCollation('accent_insensitive',
            fn ($a, $b) => strcmp(str_replace('é', 'e', $a), str_replace('é', 'e', $b)));
        DB::statement('CREATE TEMP VIEW hashtags AS SELECT id, name COLLATE accent_insensitive AS name FROM main.hashtags');
        try {
            $uri = 'https://other.example/tag/cafe';
            $message = $this->receive($uri, [
                'tag' => [], 'attachment' => ['type' => 'Hashtag', 'name' => '#cafe', 'href' => $uri],
            ]);
            $this->assertNull($message->quoted_hashtag_id);
            $this->assertStringContainsString($uri, $message->body);
            $this->assertSame(Notification::TYPE_DIRECT_MESSAGE, Notification::sole()->type);
        } finally {
            DB::statement('DROP VIEW temp.hashtags');
        }
    }

    public function test_only_valid_explicit_hashtag_attachments_create_shares(): void
    {
        Http::fake();
        $url = 'https://other.example/tag/viaggi';
        $tag = ['type' => 'Hashtag', 'href' => $url, 'name' => '#viaggi'];
        foreach (['#', '#two words', ['invalid'], str_repeat('a', 101)] as $name) {
            $message = $this->receive($url, ['tag' => [], 'attachment' => [array_replace($tag, ['name' => $name])]]);
            $this->assertNull($message->quoted_hashtag_id);
            $this->assertStringContainsString($url, $message->body);
        }
        $this->assertNull($this->receive($url, ['tag' => [], 'attachment' => [$tag],
            'to' => [NoteSerializer::PUBLIC_STREAM], 'cc' => [$this->recipient->actor->uri]])->quoted_hashtag_id);
        $this->assertDatabaseCount('hashtags', 0);
        $this->assertNull($this->receive($url, ['tag' => [$tag]])->quoted_hashtag_id);
        $this->assertSame(Hashtag::sole()->id, $this->receive($url, ['tag' => [], 'attachment' => [$tag]])->quoted_hashtag_id);
        Http::assertNothingSent();
    }

    public function test_attachments_coexist_with_media_and_duplicate_object_links(): void
    {
        Http::fake();
        $profile = $this->createRemoteActor('carol', 'other.example');
        $image = ['type' => 'Image', 'mediaType' => 'image/png', 'url' => 'https://other.example/image.png'];
        $link = $this->link($profile->uri);
        $url = 'https://other.example/@carol';
        $message = $this->receive($url, ['attachment' => [$image, $link], 'tag' => [$link + ['name' => $url]]]);
        $this->assertSame($profile->id, $message->quoted_actor_id);
        $this->assertSame($image['url'], $message->media->sole()->remote_url);
        $serialized = NoteSerializer::forPost($message);
        $this->assertSame(['Image', 'Link'], array_column($serialized['attachment'], 'type'));
        $this->assertSame($image['url'], $serialized['attachment'][0]['url']);
        $this->assertSame('Guarda', $message->body);
        $this->assertSame($profile->id, $this->receive($profile->uri, ['tag' => [], 'attachment' => $link])->quoted_actor_id);
        Http::assertNothingSent();
    }

    public function test_discordant_references_preserve_text_without_fetching_or_importing(): void
    {
        Http::fake();
        $uri = 'https://other.example/users/carol';
        $other = $this->link('https://other.example/users/dana');
        $tag = ['type' => 'Hashtag', 'href' => 'https://other.example/tag/viaggi', 'name' => '#viaggi'];
        foreach ([
            ['attachment' => $other],
            ['attachment' => [$tag]],
            ['attachment' => [$tag, $this->link($uri)], 'tag' => []],
            ['attachment' => [$other], 'quoteUrl' => $uri],
        ] as $overrides) {
            $message = $this->receive($uri, $overrides);
            $this->assertStringContainsString($uri, $message->body);
            $this->assertNull($message->quoted_actor_id);
            $this->assertNull($message->quoted_post_id);
            $this->assertNull($message->quoted_hashtag_id);
        }
        $this->assertDatabaseCount('hashtags', 0);
        Http::assertNothingSent();
    }

    public function test_a_profile_link_is_not_a_mention_and_is_rendered_from_the_local_cache(): void
    {
        Http::fake();
        $profile = $this->createRemoteActor('carol', 'other.example');
        $url = 'https://other.example/@carol';
        $message = $this->receive($url, ['tag' => [
            ['type' => 'Mention', 'href' => $this->recipient->actor->uri],
            ['type' => 'Link', 'href' => $profile->uri, 'name' => $url,
                'mediaType' => 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"'],
        ]]);
        $this->assertSame('Guarda', $message->body);
        $this->assertSame($profile->id, $message->quoted_actor_id);
        $this->assertSame([$this->recipient->actor->id], $message->mentions->pluck('actor_id')->all());
        $this->actingAs($this->recipient)->get(route('messages.show', $message->conversation))
            ->assertOk()->assertSee($profile->profileUrl(), false);
        Http::assertNothingSent();
    }

    public function test_remote_bot_and_group_profiles_are_resolved_from_attachments_and_cached_links(): void
    {
        $profiles = ['Service' => Actor::TYPE_APPLICATION, 'Application' => Actor::TYPE_APPLICATION, 'Group' => Actor::TYPE_GROUP];
        $documents = [];
        foreach (array_keys($profiles) as $type) {
            $uri = 'https://social.example/users/'.strtolower($type);
            $documents[$uri] = Http::response(['type' => $type, 'id' => $uri, 'preferredUsername' => strtolower($type),
                'inbox' => $uri.'/inbox', 'publicKey' => ['id' => $uri.'#key', 'owner' => $uri,
                    'publicKeyPem' => '-----BEGIN PUBLIC KEY-----test-----END PUBLIC KEY-----']]);
        }
        Http::fake($documents);
        foreach ($profiles as $type => $expected) {
            $uri = 'https://social.example/users/'.strtolower($type);
            $actor = $this->receive($uri, ['tag' => [], 'attachment' => $this->link($uri)])->quotedActor;
            $this->assertSame($expected, $actor?->type);
            $this->assertSame($actor->id, $this->receive($uri)->quoted_actor_id);
            $actor->update(['remote_suspended' => true]);
            $this->assertNull($this->receive($uri)->quoted_actor_id);
        }
        Http::assertSentCount(count($profiles));
    }

    public function test_unknown_profiles_events_and_posts_are_fetched_from_their_origin(): void
    {
        $person = 'https://social.example/users/carol';
        $event = 'https://social.example/events/1';
        $post = 'https://social.example/posts/2';
        $public = ['attributedTo' => $person, 'to' => [NoteSerializer::PUBLIC_STREAM], 'published' => now()->toAtomString()];
        Http::fake([
            $person => Http::response(['type' => 'Person', 'id' => $person, 'preferredUsername' => 'carol',
                'inbox' => $person.'/inbox', 'publicKey' => ['id' => $person.'#main-key', 'owner' => $person,
                    'publicKeyPem' => '-----BEGIN PUBLIC KEY-----test-----END PUBLIC KEY-----']]),
            $event => Http::response(['type' => 'Event', 'id' => $event, 'name' => 'Meetup', 'startTime' => now()->addDay()->toAtomString()] + $public),
            $post => Http::response(['type' => 'Note', 'id' => $post, 'content' => '<p>Originale</p>'] + $public),
        ]);

        $this->assertSame($person, $this->receive($person, ['tag' => $this->link($person)])->quotedActor?->uri);
        $this->assertSame($event, $this->receive($event)->quotedEvent?->uri);
        $this->assertSame($post, $this->receive($post, ['quoteUrl' => $post])->quotedPost?->uri);
        $this->assertSame($post, $this->receive($post)->quotedPost?->uri);
        $this->assertSame($post, $this->receive($post, ['tag' => [], 'attachment' => [$this->link($post)]])->quotedPost?->uri);
        $this->assertSame($event, $this->receive($event, ['tag' => [], 'attachment' => [$this->link($event)]])->quotedEvent?->uri);
        Http::assertSentCount(3);
    }

    public function test_only_a_standalone_fallback_is_removed_when_a_share_is_resolved(): void
    {
        $profile = $this->createFullAccount('carol')->actor;
        $uri = $profile->activityPubId();
        $onlyLink = $this->receive($uri, ['content' => '<p><a href="'.$uri.'">'.$uri.'</a></p>']);
        $this->assertSame($profile->id, $onlyLink->quoted_actor_id);
        $this->assertSame('', $onlyLink->body);

        $text = 'RE: guarda '.$uri.' quando puoi';
        $inline = $this->receive($uri, ['content' => '<p>'.$text.'</p>']);
        $this->assertSame($profile->id, $inline->quoted_actor_id);
        $this->assertSame($text, $inline->body);
    }

    public function test_a_private_message_never_grants_access_to_the_linked_content(): void
    {
        Http::fake();
        $author = $this->createFullAccount('author')->actor;
        $post = Post::create(['actor_id' => $author->id, 'body' => 'Testo riservato', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $uri = NoteSerializer::postUri($post);
        $first = $this->receive($uri);
        $this->assertSame($post->id, $first->quoted_post_id);
        $post->update(['visibility' => 'followers']);
        foreach ([['quoteUrl' => $uri], ['quoteUrl' => $uri, 'tag' => []]] as $reference) {
            $second = $this->receive($uri, $reference);
            $this->assertNull($second->quoted_post_id);
            $this->assertStringContainsString($uri, $second->body);
        }
        $this->assertNull($this->receive($first->uri)->quoted_post_id);
        $event = Event::create(['actor_id' => $author->id, 'uri' => 'https://openbook.test/eventi/1',
            'name' => 'Segreto', 'status' => 'scheduled', 'visibility' => 'direct', 'start_at' => now()->addDay()]);
        $this->assertNull($this->receive($event->uri)->quoted_event_id);

        $this->actingAs($this->recipient)->get(route('messages.show', $first->conversation))
            ->assertOk()->assertDontSee('Testo riservato');
        $this->getJson(route('messages.feed', $first->conversation))->assertOk()
            ->assertJsonPath('messages.0.quote_html', '')->assertDontSee('Testo riservato');
        Http::assertNothingSent();
    }

    public function test_unresolved_or_misleading_links_keep_the_original_text(): void
    {
        $url = 'https://other.example/events/1';
        $wrong = 'https://other.example/events/2';
        Http::fake([
            $url => Http::response(['type' => 'Event', 'id' => $wrong, 'name' => 'Fake',
                'attributedTo' => $this->sender->uri, 'startTime' => now()->toAtomString(), 'to' => [NoteSerializer::PUBLIC_STREAM]]),
            $wrong => Http::response('', 404),
        ]);
        foreach ([$url, $wrong] as $uri) {
            $message = $this->receive($uri);
            $this->assertNull($message->quoted_event_id);
            $this->assertStringContainsString($uri, $message->body);
        }
        $this->assertSame(Notification::TYPE_DIRECT_MESSAGE, Notification::sole()->type);
        $this->assertDatabaseCount('events', 0);
        Http::assertSentCount(2);
    }

    public function test_redirects_and_foreign_event_attributions_cannot_supply_a_card(): void
    {
        $uri = 'https://other.example/events/1';
        $redirect = 'https://other.example/redirect';
        Http::fake([
            $redirect => Http::response('', 302, ['Location' => $uri]),
            $uri => Http::response(['type' => 'Event', 'id' => $uri, 'name' => 'Fake',
                'attributedTo' => $this->sender->uri, 'startTime' => now()->toAtomString(), 'to' => [NoteSerializer::PUBLIC_STREAM]]),
        ]);
        foreach ([$redirect, $uri] as $link) {
            $this->assertStringContainsString($link, $this->receive($link)->body);
        }
        $this->assertDatabaseCount('events', 0);
        Http::assertSentCount(2);
    }

    public function test_ambiguous_unqualified_and_blocked_links_do_not_trigger_requests(): void
    {
        Http::fake();
        DomainBlock::create(['domain' => 'blocked.example']);
        $uri = 'https://other.example/users/carol';
        $other = 'https://other.example/users/dana';
        foreach ([
            [$this->link($uri), $this->link($other)],
            [['type' => 'Link', 'mediaType' => 'text/html', 'href' => $uri]],
            [['type' => 'Link', 'mediaType' => 'application/activity+json', 'href' => ['invalid']]],
        ] as $tags) {
            $this->assertStringContainsString($uri, $this->receive($uri, ['tag' => $tags])->body);
        }
        $this->assertNull($this->receive('https://blocked.example/users/carol')->quoted_actor_id);
        $this->assertNull($this->receive($uri, ['quoteUrl' => $other])->quoted_actor_id);
        Http::assertNothingSent();
    }

    public function test_a_public_note_with_an_object_link_does_not_import_a_message_share(): void
    {
        Http::fake();
        $uri = 'https://other.example/users/carol';
        $post = $this->receive($uri, ['to' => [NoteSerializer::PUBLIC_STREAM], 'cc' => [$this->recipient->actor->uri]]);
        $this->assertNull($post->conversation_id);
        $this->assertNull($post->quoted_actor_id);
        $this->assertStringContainsString($uri, $post->body);
        Http::assertNothingSent();
    }
}
