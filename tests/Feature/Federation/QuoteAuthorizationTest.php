<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\PostComposer;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxItem;
use App\Federation\Quotes\QuoteAuthorization;
use App\Federation\Quotes\QuoteRequestHandler;
use App\Federation\Serialization\ActivitySerializer;
use App\Federation\Serialization\NoteSerializer;
use App\Jobs\Federation\DeliverActivityJob;
use App\Jobs\Federation\ProcessInboxActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\ReceivesSignedActivities;
use Tests\TestCase;

class QuoteAuthorizationTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, ReceivesSignedActivities, RefreshDatabase;

    private Post $post;

    private Actor $bob;

    private array $requestActivity;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        $this->post = app(PostComposer::class)->compose($this->createFullAccount('alice')->actor, [
            'body' => 'Original', 'visibility' => Post::VISIBILITY_PUBLIC,
        ]);
        $this->bob = $this->createRemoteActor('bob');
        $this->requestActivity = [
            'id' => $this->bob->uri.'/quote_requests/123',
            'type' => 'QuoteRequest',
            'actor' => $this->bob->uri,
            'object' => NoteSerializer::postUri($this->post),
            'instrument' => [
                'type' => 'Note',
                'id' => $this->bob->uri.'/statuses/123',
                'attributedTo' => $this->bob->uri,
                'quote' => NoteSerializer::postUri($this->post),
                'content' => 'Remote comment',
            ],
        ];
    }

    public function test_public_post_advertises_automatic_approval_consistently(): void
    {
        $path = 'interactionPolicy.canQuote.automaticApproval';
        $expected = [NoteSerializer::PUBLIC_STREAM];
        $this->get($this->requestActivity['object'], ['Accept' => 'application/activity+json'])
            ->assertOk()->assertJsonPath($path, $expected);
        $this->get('/users/alice/outbox?page=1')->assertOk()->assertJsonPath('orderedItems.0.object.'.$path, $expected);
        foreach ([ActivitySerializer::create($this->post), ActivitySerializer::update($this->post)] as $activity) {
            $this->assertSame($expected, data_get($activity['object'], $path));
        }
    }

    public function test_signed_request_grants_one_verifiable_authorization_without_importing_the_quote(): void
    {
        $activity = $this->requestActivity;
        $receipt = $this->receiveSigned($activity, $this->bob);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
        $grant = QuoteAuthorization::query()->sole();
        Http::fake();
        $accept = Queue::pushed(DeliverActivityJob::class)->sole();
        app()->call([$accept, 'handle']);
        Http::assertSent(function ($request) use ($activity, $grant) {
            $response = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

            return $request->method() === 'POST' && $request->hasHeader('Signature')
                && $request->url() === $this->bob->deliveryInboxUrl()
                && $response['type'] === 'Accept' && $response['object'] === $activity['id']
                && $response['result'] === $grant->uri() && $response['actor'] === $this->post->actor->activityPubId();
        });
        $this->get($grant->uri())->assertOk()->assertJson([
            'id' => $grant->uri(), 'type' => 'QuoteAuthorization',
            'attributedTo' => $this->post->actor->activityPubId(),
            'interactionTarget' => $activity['object'], 'interactingObject' => $activity['instrument']['id'],
        ])->assertDontSee('Remote comment')->assertDontSee('Original');
        $handler = app(QuoteRequestHandler::class);
        $this->assertTrue($handler->receive($activity, $this->bob, $this->post->actor));
        $activity['instrument']['id'] .= '4';
        $this->assertFalse($handler->receive($activity, $this->bob, null));
        $this->assertSame($grant->id, QuoteAuthorization::query()->sole()->id);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('announces', 0);
    }

    public function test_long_case_sensitive_request_ids_survive_the_signed_inbox(): void
    {
        $activity = $this->requestActivity;
        $firstId = $activity['id'].'/'.str_repeat('a', 256);
        $ids = [$firstId.'A', $firstId.'a'];
        foreach ($ids as $id) {
            $activity['id'] = $id;
            $receipt = $this->receiveSigned($activity, $this->bob);
            $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
            $this->assertLessThanOrEqual(255, strlen($receipt->remote_activity_uri));
            Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['object'] === $id);
        }
        $this->assertEqualsCanonicalizing($ids, QuoteAuthorization::query()->pluck('request_uri')->all());
    }

    public function test_uri_instrument_and_revocation_invalidate_a_queued_accept(): void
    {
        $activity = $this->requestActivity;
        $note = $activity['instrument'];
        $activity['instrument'] = $note['id'];
        Http::fake([$note['id'] => Http::response($note)]);
        $handler = app(QuoteRequestHandler::class);
        $this->assertTrue($handler->receive($activity, $this->bob, null));
        $grant = QuoteAuthorization::query()->sole();
        $accept = Queue::pushed(DeliverActivityJob::class)->first(fn ($job) => $job->activity['type'] === 'Accept');
        $this->post->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $this->get($grant->uri())->assertNotFound();
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['type'] === 'Delete' && $job->activity['object'] === $grant->uri());
        $this->post->update(['visibility' => Post::VISIBILITY_PUBLIC]);
        $this->assertFalse($handler->receive($activity, $this->bob, null));
        app()->call([$accept, 'handle']);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        $this->get($grant->uri())->assertNotFound();
    }

    public function test_queued_accept_cannot_bypass_revocation_after_a_domain_change(): void
    {
        Http::fake();
        app(QuoteRequestHandler::class)->receive($this->requestActivity, $this->bob, null);
        $accept = Queue::pushed(DeliverActivityJob::class)->sole();
        $this->post->update(['status' => Post::STATUS_DELETED]);

        URL::forceRootUrl('https://changed.example');
        try {
            app()->call([$accept, 'handle']);
        } finally {
            URL::forceRootUrl(null);
        }
        Http::assertNothingSent();
    }

    public function test_changing_community_revokes_only_when_the_post_stops_being_public(): void
    {
        $owner = $this->post->actor->user;
        $registrar = app(CommunityRegistrar::class);
        $public = $registrar->register($owner, ['slug' => 'opengroup', 'name' => 'Open']);
        $private = $registrar->register($owner, ['slug' => 'closedgroup', 'name' => 'Closed', 'is_private' => true]);

        app(QuoteRequestHandler::class)->receive($this->requestActivity, $this->bob, null);
        $grant = QuoteAuthorization::query()->sole();
        $this->post->update(['community_id' => $public->id]);
        $this->get($grant->uri())->assertOk();
        $this->post->update(['community_id' => $private->id]);
        $this->get($grant->uri())->assertNotFound();
        $this->assertNotNull($grant->fresh()->revoked_at);
    }

    public function test_temporary_failure_retries_then_post_deletion_revokes_the_grant(): void
    {
        $activity = $this->requestActivity;
        $note = $activity['instrument'];
        $activity['instrument'] = $note['id'];
        Http::fake([$note['id'] => Http::sequence()->push('', 503)->push($note)]);
        $item = $this->receiveSigned($activity, $this->bob, process: false);
        $job = new ProcessInboxActivityJob($item->id);
        try {
            app()->call([$job, 'handle']);
            $this->fail('A temporary failure must be retried.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Quote instrument temporarily unavailable.', $exception->getMessage());
        }
        $this->assertSame(InboxItem::STATUS_PENDING, $item->fresh()->status);
        $this->assertDatabaseCount('quote_authorizations', 0);
        app()->call([$job, 'handle']);
        $grant = QuoteAuthorization::query()->sole();
        $this->get($grant->uri())->assertOk();
        $this->post->update(['status' => Post::STATUS_DELETED]);
        $this->get($grant->uri())->assertNotFound();
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['type'] === 'Delete' && $job->activity['object'] === $grant->uri());
    }

    public function test_remote_suspension_prevents_approval_and_remote_copies_do_not_advertise_local_policy(): void
    {
        $this->bob->remote_suspended = true;
        $this->assertFalse(app(QuoteRequestHandler::class)->receive($this->requestActivity, $this->bob, null));
        $this->post->uri = $this->bob->uri.'/statuses/2';
        $this->assertArrayNotHasKey('interactionPolicy', NoteSerializer::forPost($this->post));
        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    public function test_invalid_instruments_and_wrong_inboxes_are_ignored(): void
    {
        Http::fake();
        $handler = app(QuoteRequestHandler::class);
        $this->assertFalse($handler->receive($this->requestActivity, $this->bob, $this->createFullAccount('other')->actor));
        foreach (['id', 'actor', 'instrument.id', 'instrument.attributedTo', 'instrument.quote', 'object'] as $field) {
            $activity = $this->requestActivity;
            data_set($activity, $field, 'https://other.example/wrong');
            $this->assertFalse($handler->receive($activity, $this->bob, null), $field);
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('quote_authorizations', 0);
        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    public function test_non_public_posts_are_never_advertised_or_authorized(): void
    {
        foreach ([Post::VISIBILITY_UNLISTED, Post::VISIBILITY_FOLLOWERS, Post::VISIBILITY_DIRECT] as $visibility) {
            $this->post->update(['visibility' => $visibility]);
            $this->assertArrayNotHasKey('interactionPolicy', NoteSerializer::forPost($this->post->fresh()));
            $this->assertTrue(app(QuoteRequestHandler::class)->receive($this->requestActivity, $this->bob, $this->post->actor));
        }
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['type'] === 'Reject' && ! isset($job->activity['result']));
        $this->assertDatabaseCount('quote_authorizations', 0);
    }

    public function test_public_visibility_does_not_override_community_privacy(): void
    {
        $community = app(CommunityRegistrar::class)->register($this->post->actor->user, ['slug' => 'groupname', 'name' => 'Group', 'is_private' => true]);
        $this->post->update(['community_id' => $community->id]);
        $this->assertArrayNotHasKey('interactionPolicy', NoteSerializer::forPost($this->post->fresh()));
        $this->assertFalse(app(QuoteRequestHandler::class)->receive($this->requestActivity, $this->bob, null));
        Queue::assertNotPushed(DeliverActivityJob::class);
        $this->assertDatabaseCount('quote_authorizations', 0);
        $community->update(['is_private' => false]);
        $this->assertArrayHasKey('interactionPolicy', NoteSerializer::forPost($this->post->fresh()));
    }
}
