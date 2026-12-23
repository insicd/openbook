<?php

namespace Tests\Feature\Federation;

use App\Application\Services\PostComposer;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostAttachment;
use App\Federation\Actors\Actor;
use App\Federation\Serialization\NoteSerializer;
use App\Infrastructure\Media\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class RemotePostRefreshTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private function createRemotePost(Actor $author, string $suffix = '1'): Post
    {
        return Post::query()->create([
            'actor_id' => $author->id,
            'uri' => $author->uri.'/statuses/'.$suffix,
            'body' => 'Versione precedente del post remoto.',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'replies_fetched_at' => now(),
        ]);
    }

    public function test_remote_post_menu_offers_fetch_updates_for_authenticated_users(): void
    {
        $viewer = $this->createFullAccount('refreshviewer');
        $author = $this->createRemoteActor('refreshauthor');
        $post = $this->createRemotePost($author);

        $this->actingAs($viewer)
            ->get(route('world.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee(__('openbook.posts.fetch_updates'), false)
            ->assertSee(route('posts.fetch_updates', $post), false);
    }

    public function test_local_posts_do_not_offer_fetch_updates(): void
    {
        $author = $this->createFullAccount('refreshlocal');
        app(PostComposer::class)->compose($author->actor, [
            'body' => 'Post locale senza refresh remoto.',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        $this->actingAs($author)
            ->get(route('feed.index'))
            ->assertOk()
            ->assertDontSee(__('openbook.posts.fetch_updates'), false);
    }

    public function test_fetch_updates_refreshes_body_and_replies_ignoring_ttl(): void
    {
        $viewer = $this->createFullAccount('refreshforce');
        $author = $this->createRemoteActor('refreshforceauthor');
        $replier = $this->createRemoteActor('refreshreplier', 'altro.example');
        $post = $this->createRemotePost($author, 'force');

        $repliesPageUrl = $post->uri.'/replies?page=1';
        $replyUri = $replier->uri.'/statuses/new-reply';

        Http::fake([
            $post->uri => Http::response([
                'id' => $post->uri,
                'type' => 'Note',
                'attributedTo' => $author->uri,
                'content' => '<p>Testo aggiornato dal server remoto.</p>',
                'contentMap' => ['it' => '<p>Testo aggiornato dal server remoto.</p>'],
                'published' => now()->subDay()->toAtomString(),
                'to' => ['https://www.w3.org/ns/activitystreams#Public'],
                'replies' => [
                    'id' => $post->uri.'/replies',
                    'type' => 'Collection',
                    'first' => $repliesPageUrl,
                ],
            ], 200, ['Content-Type' => 'application/activity+json']),
            $repliesPageUrl => Http::response([
                'id' => $repliesPageUrl,
                'type' => 'CollectionPage',
                'partOf' => $post->uri.'/replies',
                'items' => [[
                    'id' => $replyUri,
                    'type' => 'Note',
                    'attributedTo' => $replier->uri,
                    'inReplyTo' => $post->uri,
                    'content' => '<p>Nuovo commento remoto.</p>',
                    'published' => now()->subHour()->toAtomString(),
                    'to' => ['https://www.w3.org/ns/activitystreams#Public'],
                ]],
            ], 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $this->actingAs($viewer)
            ->from(route('posts.show', $post))
            ->post(route('posts.fetch_updates', $post))
            ->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('status', __('openbook.posts.updates_fetched'));

        $this->assertSame('Testo aggiornato dal server remoto.', $post->fresh()->body);
        $this->assertSame('it', $post->fresh()->language);
        $this->assertDatabaseHas('comments', [
            'post_id' => $post->id,
            'uri' => $replyUri,
            'body' => 'Nuovo commento remoto.',
        ]);
        $this->assertSame(1, Comment::query()->where('post_id', $post->id)->count());
    }

    public function test_fetch_updates_repairs_an_existing_local_quote_at_the_same_revision(): void
    {
        $viewer = $this->createFullAccount('quoterefresh');
        $original = app(PostComposer::class)->compose($viewer->actor, ['body' => 'Originale']);
        $uri = NoteSerializer::postUri($original);
        $author = $this->createRemoteActor('quoter');
        $post = $this->createRemotePost($author);
        $updated = now()->subHour()->startOfSecond();
        $post->update(['body' => "RE: {$uri}\n\nCommento", 'remote_updated_at' => $updated]);

        Http::fake([$post->uri => Http::response([
            'id' => $post->uri, 'type' => 'Note', 'attributedTo' => $author->uri,
            'content' => '<p>RE: '.$uri.'</p><p>Commento</p>', 'quote' => $uri,
            'published' => $post->published_at->toAtomString(), 'updated' => $updated->toAtomString(),
            'to' => [NoteSerializer::PUBLIC_STREAM],
        ], 200, ['Content-Type' => 'application/activity+json'])]);

        $this->actingAs($viewer)->post(route('posts.fetch_updates', $post))->assertRedirect();
        $post->refresh();
        $this->assertSame($original->id, $post->quoted_post_id);
        $this->assertSame('Commento', $post->body);
    }

    public function test_fetch_updates_can_repair_attachments_at_the_same_remote_version(): void
    {
        $viewer = $this->createFullAccount('refreshmedia');
        $author = $this->createRemoteActor('refreshmediaauthor');
        $post = $this->createRemotePost($author, 'media');
        $updated = now()->subHour()->startOfSecond();
        $post->forceFill(['remote_updated_at' => $updated])->save();
        $oldMedia = Media::query()->create([
            'actor_id' => $author->id,
            'disk' => 'remote',
            'path' => 'remote/old-photo',
            'remote_url' => 'https://cdn.example/first.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 0,
        ]);
        PostAttachment::query()->create([
            'post_id' => $post->id,
            'media_id' => $oldMedia->id,
            'position' => 0,
        ]);
        $images = [
            'https://cdn.example/first.jpg',
            'https://cdn.example/second.jpg',
            'https://cdn.example/third.jpg',
            'https://cdn.example/fourth.jpg',
        ];

        $attachments = array_map(
            fn (string $url): array => ['type' => 'Document', 'mediaType' => 'image/jpeg', 'url' => $url],
            $images,
        );
        $attachments[0]['schema:encoding'] = [
            'schema:encodingFormat' => 'image/avif',
            'schema:contentUrl' => 'https://cdn.example/first_hdr.avif',
        ];

        Http::fake([$post->uri => Http::response([
            'id' => $post->uri,
            'type' => 'Note',
            'attributedTo' => $author->uri,
            'content' => '<p>Versione corrente.</p>',
            'published' => $post->published_at->toAtomString(),
            'updated' => $updated->toAtomString(),
            'to' => ['https://www.w3.org/ns/activitystreams#Public'],
            'attachment' => $attachments,
        ], 200, ['Content-Type' => 'application/activity+json'])]);

        $this->actingAs($viewer)
            ->from(route('posts.show', $post))
            ->post(route('posts.fetch_updates', $post))
            ->assertRedirect(route('posts.show', $post));

        $this->assertSame('Versione corrente.', $post->fresh()->body);
        $images[0] = 'https://cdn.example/first_hdr.avif';
        $this->assertSame($images, $post->media()->pluck('remote_url')->all());
    }

    public function test_fetch_updates_with_own_local_reply_in_remote_collection_does_not_error(): void
    {
        $viewer = $this->createFullAccount('localreplyrefresh');
        // URI legacy /@user: prima del repair, resolveByUri non riconosceva
        // l'attore locale e tentava di creare un duplicato → UniqueConstraint.
        $viewer->actor->forceFill([
            'uri' => url('/@'.$viewer->actor->preferred_username),
        ])->saveQuietly();

        $author = $this->createRemoteActor('refreshwithlocal');
        $post = $this->createRemotePost($author, 'with-local');

        $localComment = Comment::query()->create([
            'post_id' => $post->id,
            'actor_id' => $viewer->actor->id,
            'body' => 'Commento fatto da questa istanza.',
            'status' => Comment::STATUS_PUBLISHED,
        ]);

        $localCommentUri = url('/comments/'.$localComment->id);
        $localActorApId = url('/users/'.$viewer->actor->preferred_username);
        $repliesPageUrl = $post->uri.'/replies?page=1';
        $otherReplier = $this->createRemoteActor('altroreply', 'altro.example');
        $otherReplyUri = $otherReplier->uri.'/statuses/other-reply';

        Http::fake([
            $post->uri => Http::response([
                'id' => $post->uri,
                'type' => 'Note',
                'attributedTo' => $author->uri,
                'content' => '<p>Post remoto.</p>',
                'published' => now()->subDay()->toAtomString(),
                'to' => ['https://www.w3.org/ns/activitystreams#Public'],
                'replies' => [
                    'id' => $post->uri.'/replies',
                    'type' => 'Collection',
                    'first' => $repliesPageUrl,
                ],
            ], 200, ['Content-Type' => 'application/activity+json']),
            $repliesPageUrl => Http::response([
                'id' => $repliesPageUrl,
                'type' => 'CollectionPage',
                'partOf' => $post->uri.'/replies',
                'items' => [
                    [
                        'id' => $localCommentUri,
                        'type' => 'Note',
                        'attributedTo' => $localActorApId,
                        'inReplyTo' => $post->uri,
                        'content' => '<p>Commento fatto da questa istanza.</p>',
                        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
                    ],
                    [
                        'id' => $otherReplyUri,
                        'type' => 'Note',
                        'attributedTo' => $otherReplier->uri,
                        'inReplyTo' => $post->uri,
                        'content' => '<p>Altro commento remoto.</p>',
                        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
                    ],
                ],
            ], 200, ['Content-Type' => 'application/activity+json']),
            // Non deve essere chiamato: il dominio locale e' bloccato nel resolver.
            $localActorApId => Http::response(['error' => 'should not fetch'], 500),
        ]);

        $this->actingAs($viewer)
            ->from(route('posts.show', $post))
            ->post(route('posts.fetch_updates', $post))
            ->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('status', __('openbook.posts.updates_fetched'));

        $this->assertSame(1, Comment::query()->where('post_id', $post->id)->where('actor_id', $viewer->actor->id)->count());
        $this->assertDatabaseHas('comments', [
            'post_id' => $post->id,
            'uri' => $otherReplyUri,
            'body' => 'Altro commento remoto.',
        ]);
        $this->assertSame(1, Actor::query()->where('preferred_username', $viewer->actor->preferred_username)->count());
    }

    public function test_guests_cannot_fetch_updates(): void
    {
        $author = $this->createRemoteActor('refreshguest');
        $post = $this->createRemotePost($author, 'guest');

        $this->post(route('posts.fetch_updates', $post))
            ->assertRedirect(route('login'));
    }

    public function test_fetch_updates_rejects_local_posts(): void
    {
        $author = $this->createFullAccount('refreshreject');
        $post = app(PostComposer::class)->compose($author->actor, [
            'body' => 'Locale.',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        $this->actingAs($author)
            ->post(route('posts.fetch_updates', $post))
            ->assertNotFound();
    }
}
