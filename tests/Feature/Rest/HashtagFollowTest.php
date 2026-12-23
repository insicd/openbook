<?php

namespace Tests\Feature\Rest;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class HashtagFollowTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    private const URL = '/rest/v1/hashtags/fotografia/follow';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        Http::preventStrayRequests();
    }

    private function loginAsViewer(string $name): void
    {
        Passport::actingAs($this->createFullAccount($name), ['api'], 'rest');
        $this->withToken('test-token');
    }

    public function test_unknown_tag_is_created_only_by_put_and_follow_is_idempotent(): void
    {
        $this->loginAsViewer('tagviewer');
        $none = $this->getJson(self::URL)->assertOk()->assertExactJson(['followStatus' => 'none'])
            ->assertHeader('Vary', 'Authorization, Accept-Language')->assertHeader('ETag');
        $this->deleteJson(self::URL)->assertNoContent();
        $this->assertDatabaseMissing('hashtags', ['name' => 'fotografia']);

        $this->putJson('/rest/v1/hashtags/%23Fotografia/follow')->assertCreated()
            ->assertHeader('Location', url(self::URL))->assertExactJson(['followStatus' => 'accepted']);
        $this->putJson(self::URL)->assertOk()->assertExactJson(['followStatus' => 'accepted']);
        $this->assertDatabaseCount('hashtag_follows', 1);
        $this->assertDatabaseHas('hashtags', ['name' => 'fotografia']);
        $current = $this->getJson(self::URL, ['If-None-Match' => $none->headers->get('ETag')])
            ->assertOk()->assertExactJson(['followStatus' => 'accepted']);
        $headers = ['If-None-Match' => $current->headers->get('ETag')];
        $this->getJson(self::URL, $headers)->assertStatus(304);
        $this->deleteJson(self::URL)->assertNoContent();
        $this->deleteJson(self::URL)->assertNoContent();
        $this->getJson(self::URL, $headers)->assertOk()->assertExactJson(['followStatus' => 'none']);
        $this->assertDatabaseCount('hashtag_follows', 0);
        Http::assertNothingSent();
    }

    public function test_follow_state_is_private_to_the_authenticated_actor(): void
    {
        $this->loginAsViewer('firstviewer');
        $this->putJson(self::URL)->assertCreated();
        $etag = $this->getJson(self::URL)->headers->get('ETag');

        $this->loginAsViewer('secondviewer');
        $this->getJson(self::URL, ['If-None-Match' => $etag])->assertOk()->assertExactJson(['followStatus' => 'none']);
        $this->putJson(self::URL)->assertCreated();
        $this->deleteJson(self::URL)->assertNoContent();
        $this->getJson(self::URL)->assertOk()->assertExactJson(['followStatus' => 'none']);
        $this->assertDatabaseCount('hashtag_follows', 1);
    }

    public function test_authentication_and_valid_tag_are_required(): void
    {
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->json($method, self::URL)->assertUnauthorized();
        }

        $this->loginAsViewer('tagviewer');
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->json($method, '/rest/v1/hashtags/bad-tag/follow')->assertNotFound();
        }
        $this->assertDatabaseCount('hashtag_follows', 0);
    }
}
