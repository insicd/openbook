<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommunityRegistrar;
use App\Domain\Comments\Comment;
use App\Domain\Moderation\DomainBlock;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class SearchPostUrlTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const AUTHOR = 'https://social.example/users/nora';

    private const POST = self::AUTHOR.'/statuses/123';

    private const WEB_URL = 'https://social.example/@nora/123';

    private const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->createFullAccount('searcher'));
        Http::preventStrayRequests();
        Queue::fake();
    }

    private function note(array $overrides = []): array
    {
        return array_replace([
            'id' => self::POST, 'type' => 'Note', 'attributedTo' => self::AUTHOR,
            'url' => self::WEB_URL, 'content' => '<p>Hello from <strong>Mastodon</strong>!</p>',
            'published' => '2026-12-01T10:00:00Z', 'to' => [self::PUBLIC],
            'cc' => [self::AUTHOR.'/followers'], 'inReplyTo' => null,
        ], $overrides);
    }

    private function fakeDocuments(array $documents): void
    {
        $documents += [self::AUTHOR => [
            'id' => self::AUTHOR, 'type' => 'Person', 'preferredUsername' => 'nora', 'name' => 'Nora',
            'inbox' => self::AUTHOR.'/inbox', 'outbox' => self::AUTHOR.'/outbox',
            'followers' => self::AUTHOR.'/followers',
            'publicKey' => ['id' => self::AUTHOR.'#main-key', 'owner' => self::AUTHOR,
                'publicKeyPem' => '-----BEGIN PUBLIC KEY-----test-----END PUBLIC KEY-----'],
        ]];
        Http::fake(function ($request) use ($documents) {
            $document = $documents[$request->url()] ?? null;

            return $document === null ? Http::response('', 404)
                : Http::response($document, 200, ['Content-Type' => is_array($document) ? 'application/activity+json' : 'text/html']);
        });
    }

    private function search(string $url): TestResponse
    {
        return $this->from(route('search.create'))->get(route('search.create', ['q' => $url]));
    }

    public function test_a_mastodon_post_url_imports_its_author_and_post_without_inbox_side_effects(): void
    {
        $this->fakeDocuments([self::WEB_URL => $this->note([
            'tag' => [['type' => 'Mention', 'href' => auth()->user()->actor->uri, 'name' => '@searcher']],
        ])]);
        $response = $this->search(self::WEB_URL);
        $post = Post::query()->where('uri', self::POST)->sole();
        $response->assertRedirect(route('posts.show', $post));
        $this->assertSame(self::AUTHOR, $post->actor->uri);
        $this->assertSame('Nora', $post->actor->name);
        $this->assertFalse($post->actor->isLocal());
        $this->assertStringContainsString('Mastodon', $post->body);
        $this->assertSame('public', $post->visibility);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('inbox_items', 0);
        $this->assertSame(0, Actor::query()->where('type', Actor::TYPE_FEED)->count());
        Queue::assertNotPushed(DeliverActivityJob::class);

        Http::fake();
        $this->search(self::POST)->assertRedirect(route('posts.show', $post));
        Http::assertNothingSent();
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_an_html_post_link_prefers_its_activitypub_alternate_to_a_guessed_handle(): void
    {
        $unrelated = $this->createRemoteActor('123', 'social.example');
        $this->fakeDocuments([
            self::WEB_URL => '<html><head><link rel="alternate" type="application/activity+json" href="'.self::POST.'"></head></html>',
            self::POST => $this->note(),
            'https://social.example/.well-known/webfinger?resource='.urlencode('acct:123@social.example') => [
                'subject' => 'acct:123@social.example',
                'links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => $unrelated->uri]],
            ],
        ]);
        $response = $this->search(self::WEB_URL);
        $post = Post::query()->where('uri', self::POST)->sole();
        $response->assertRedirect(route('posts.show', $post));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/.well-known/webfinger'));
    }

    public function test_a_copy_on_another_instance_is_verified_at_the_origin(): void
    {
        $copy = 'https://copy.example/@nora@social.example/999';
        $this->fakeDocuments([
            $copy => $this->note(['content' => '<p>Forged copy</p>']),
            self::POST => $this->note(),
        ]);
        $response = $this->search($copy);
        $post = Post::query()->where('uri', self::POST)->sole();
        $response->assertRedirect(route('posts.show', $post));
        $this->assertStringNotContainsString('Forged', $post->body);
        Http::assertSent(fn ($request) => $request->url() === self::POST);
    }

    public function test_an_unlisted_post_can_be_opened_by_its_explicit_url(): void
    {
        $this->fakeDocuments([self::POST => $this->note(['to' => [self::AUTHOR.'/followers'], 'cc' => [self::PUBLIC]])]);
        $response = $this->search(self::POST);
        $post = Post::query()->where('uri', self::POST)->sole();
        $this->assertSame('unlisted', $post->visibility);
        $response->assertRedirect(route('posts.show', $post));
    }

    public function test_restricted_and_invalid_posts_do_not_fall_through_to_rss(): void
    {
        foreach ([
            ['to' => [self::AUTHOR.'/followers'], 'cc' => []],
            ['to' => [self::PUBLIC], 'directMessage' => true],
            ['attributedTo' => 'https://victim.example/users/other'],
            ['id' => ['id' => self::POST]],
            ['published' => 'invalid-date'],
        ] as $overrides) {
            $this->fakeDocuments([self::POST => $this->note($overrides)]);
            $this->search(self::POST)->assertRedirect(route('search.create'))
                ->assertSessionHasErrors(['q' => __('openbook.search.errors.post_not_found')]);
        }
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('comments', 0);
        $this->assertSame(0, Actor::query()->where('type', Actor::TYPE_FEED)->count());
    }

    public function test_a_copy_cannot_import_a_missing_or_different_canonical_object(): void
    {
        foreach ([null, $this->note(['id' => self::POST.'-different'])] as $canonical) {
            $this->fakeDocuments(['https://copy.example/post' => $this->note(), self::POST => $canonical]);
            $this->search('https://copy.example/post')->assertSessionHasErrors('q');
        }
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_a_copy_cannot_bypass_a_block_on_the_original_domain(): void
    {
        DomainBlock::create(['domain' => 'social.example']);
        $this->fakeDocuments(['https://copy.example/post' => $this->note(), self::POST => $this->note()]);
        $this->search('https://copy.example/post')->assertSessionHasErrors('q');
        Http::assertNotSent(fn ($request) => $request->url() === self::POST || $request->url() === self::AUTHOR);
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_suspended_authors_are_not_imported_even_when_their_document_is_public(): void
    {
        $this->createRemoteActor('nora', 'social.example', ['uri' => self::AUTHOR, 'remote_suspended' => true]);
        $this->fakeDocuments([self::POST => $this->note()]);
        $this->search(self::POST)->assertSessionHasErrors('q');
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_a_reply_url_imports_the_thread_and_opens_the_comment(): void
    {
        $child = self::AUTHOR.'/statuses/125';
        $parent = self::AUTHOR.'/statuses/124';
        $rootAuthor = $this->createRemoteActor('rita', 'social.example');
        $rootUri = $rootAuthor->uri.'/statuses/100';
        $this->fakeDocuments([
            $child => $this->note(['id' => $child, 'inReplyTo' => $parent, 'content' => '<p>Child</p>']),
            $parent => $this->note(['id' => $parent, 'inReplyTo' => $rootUri, 'content' => '<p>Parent</p>']),
            $rootUri => $this->note(['id' => $rootUri, 'attributedTo' => $rootAuthor->uri]),
        ]);
        $response = $this->search($child);
        $post = Post::query()->sole();
        $comment = Comment::query()->where('uri', $child)->sole();
        $response->assertRedirect(route('comments.show', $comment));
        $this->assertSame($post->id, $comment->post_id);
        $this->assertSame($parent, $comment->parent->uri);
        $this->assertSame(2, $post->comments_count);
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNotPushed(DeliverActivityJob::class);
        $this->search($child)->assertRedirect(route('comments.show', $comment));
        $this->assertDatabaseCount('comments', 2);

        $post->actor->forceFill(['remote_suspended' => true])->save();
        $this->search($child)->assertSessionHasErrors('q');
    }

    public function test_missing_parents_cycles_and_excessive_depth_do_not_create_orphan_comments(): void
    {
        $this->fakeDocuments([self::POST => $this->note(['inReplyTo' => self::POST.'-missing'])]);
        $this->search(self::POST)->assertSessionHasErrors('q');
        $this->fakeDocuments([self::POST => $this->note(['inReplyTo' => self::POST])]);
        $this->search(self::POST)->assertSessionHasErrors('q');
        $documents = [];
        for ($i = 0; $i < 10; $i++) {
            $uri = self::POST.'/'.$i;
            $documents[$uri] = $this->note(['id' => $uri, 'inReplyTo' => self::POST.'/'.($i + 1)]);
        }
        $this->fakeDocuments($documents);
        $this->search(self::POST.'/0')->assertSessionHasErrors('q');
        Http::assertNotSent(fn ($request) => $request->url() === self::POST.'/5');
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_a_public_reply_cannot_be_imported_into_a_private_community_thread(): void
    {
        $viewer = auth()->user();
        $community = app(CommunityRegistrar::class)->register($viewer, [
            'slug' => 'closed', 'name' => 'Closed community', 'is_private' => true,
        ]);
        $post = Post::create([
            'actor_id' => $viewer->actor->id, 'community_id' => $community->id,
            'body' => 'Private community discussion', 'visibility' => Post::VISIBILITY_PUBLIC,
            'status' => Post::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $this->fakeDocuments([self::POST => $this->note(['inReplyTo' => route('posts.show', $post)])]);
        $this->search(self::POST)->assertSessionHasErrors('q');
        $this->assertDatabaseCount('comments', 0);
        $this->assertSame(0, $post->fresh()->comments_count);
    }

    public function test_a_deleted_cached_post_is_not_republished_by_search(): void
    {
        $this->fakeDocuments([self::POST => $this->note()]);
        $this->search(self::POST);
        $post = Post::query()->sole();
        $post->forceFill(['status' => Post::STATUS_DELETED])->save();
        $this->search(self::POST)->assertSessionHasErrors('q');
        $this->assertSame(Post::STATUS_DELETED, $post->fresh()->status);
        $this->assertDatabaseCount('posts', 1);
    }
}
