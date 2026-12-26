<?php

namespace Tests\Feature\Rest;

use App\Domain\Accounts\User;
use App\Domain\Comments\Comment;
use App\Domain\Messaging\Conversation;
use App\Domain\Moderation\Report;
use App\Domain\Posts\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $viewer;

    private Post $post;

    private Comment $comment;

    private string $postUrl;

    private string $commentUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $this->viewer = $this->createFullAccount('reportviewer');
        Passport::actingAs($this->viewer, ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
        $author = $this->createFullAccount('reportauthor');
        $remote = $this->createRemoteActor('remotereply');
        $this->post = Post::create([
            'actor_id' => $author->actor->id, 'body' => 'Post', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now(),
        ]);
        $this->comment = Comment::create([
            'post_id' => $this->post->id, 'actor_id' => $remote->id, 'uri' => $remote->uri.'/comments/1',
            'body' => 'Reply', 'status' => 'published',
        ]);
        $base = '/rest/v1/posts/'.$this->post->id;
        $this->postUrl = $base.'/reports';
        $this->commentUrl = $base.'/comments/'.$this->comment->id.'/reports';
    }

    public function test_reports_reach_local_moderation_once_per_target_and_keep_the_original_reason(): void
    {
        foreach ([$this->postUrl, $this->commentUrl] as $url) {
            $response = $this->postJson($url, ['reason' => 'harassment', 'details' => '  Example  '])->assertNoContent();
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->postJson($url, ['reason' => 'spam'])->assertNoContent();
        }
        $this->assertDatabaseCount('reports', 2);
        $expected = ['reporter_id' => $this->viewer->id, 'reason' => 'harassment',
            'details' => 'Example', 'status' => Report::STATUS_OPEN];
        $this->assertDatabaseHas('reports', $expected + ['post_id' => $this->post->id, 'comment_id' => null]);
        $this->assertDatabaseHas('reports', $expected + ['post_id' => null, 'comment_id' => $this->comment->id]);
        Http::assertNothingSent();
    }

    public function test_both_targets_require_a_visible_published_post_outside_conversations(): void
    {
        $conversation = Conversation::create(['participant_low_id' => $this->viewer->actor->id,
            'participant_high_id' => $this->post->actor_id]);
        foreach ([['visibility' => 'followers'], ['visibility' => 'public', 'status' => 'deleted'],
            ['status' => 'published', 'conversation_id' => $conversation->id]] as $changes) {
            $this->post->update($changes);
            foreach ([$this->postUrl, $this->commentUrl] as $url) {
                $this->postJson($url, ['reason' => 'spam'])->assertNotFound()->assertJsonPath('status', 404);
            }
        }
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_reported_comment_must_be_published_and_belong_to_the_requested_post(): void
    {
        $other = $this->post->replicate();
        $other->save();
        $this->postJson(str_replace($this->post->id, $other->id, $this->commentUrl), ['reason' => 'spam'])->assertNotFound();
        $this->comment->update(['status' => 'deleted']);
        $this->postJson($this->commentUrl, ['reason' => 'spam'])->assertNotFound();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_own_content_cannot_be_reported(): void
    {
        $this->post->update(['actor_id' => $this->viewer->actor->id]);
        $this->comment->update(['actor_id' => $this->viewer->actor->id]);
        foreach ([$this->postUrl, $this->commentUrl] as $url) {
            $this->postJson($url, ['reason' => 'spam'])->assertForbidden();
        }
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_another_authors_comment_can_be_reported_on_your_own_post(): void
    {
        $this->post->update(['actor_id' => $this->viewer->actor->id, 'visibility' => 'followers']);
        $this->postJson($this->commentUrl, ['reason' => 'other'])->assertNoContent();
        $this->assertDatabaseHas('reports', ['comment_id' => $this->comment->id, 'reporter_id' => $this->viewer->id]);
    }

    public function test_reports_require_bearer_authentication_and_api_scope(): void
    {
        $this->withoutHeader('Authorization')->postJson($this->postUrl, ['reason' => 'spam'])->assertUnauthorized();
        Passport::actingAs($this->viewer, [], 'rest');
        $this->withToken('test-token')->postJson($this->commentUrl, ['reason' => 'spam'])->assertForbidden();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_only_supported_json_fields_and_reasons_are_accepted(): void
    {
        $this->post($this->postUrl, ['reason' => 'spam'])->assertStatus(415);
        $this->call('POST', $this->postUrl, [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer test-token'], '{')->assertBadRequest();
        foreach ([[], ['reason' => 'SPAM'], ['reason' => ['spam']], ['reason' => 'other', 'details' => str_repeat('x', 1001)],
            ['reason' => 'hate', 'reporterId' => $this->post->actor_id]] as $body) {
            $this->postJson($this->commentUrl, $body)->assertUnprocessable()->assertJsonPath('status', 422);
        }
        $this->assertDatabaseCount('reports', 0);
        $this->postJson($this->postUrl, ['reason' => 'illegal', 'details' => str_repeat('x', 1000)])->assertNoContent();
        $this->postJson($this->commentUrl, ['reason' => 'hate', 'details' => null])->assertNoContent();
    }

    public function test_post_and_comment_reports_share_a_separate_rate_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson($this->postUrl, ['reason' => 'spam'])->assertNoContent();
        }
        $this->postJson($this->commentUrl, ['reason' => 'spam'])->assertStatus(429)->assertHeader('Retry-After');
        $this->getJson('/rest/v1/instance')->assertOk();
        Passport::actingAs($this->createFullAccount('secondreporter'), ['api'], 'rest');
        $this->postJson($this->commentUrl, ['reason' => 'spam'])->assertNoContent();
    }
}
