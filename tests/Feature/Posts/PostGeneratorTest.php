<?php

namespace Tests\Feature\Posts;

use App\Application\Services\PostComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class PostGeneratorTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    #[DataProvider('labels')]
    public function test_only_post_details_show_the_localized_generator_without_version(string $locale, array $generator, ?string $label): void
    {
        Queue::fake();
        $author = $this->createFullAccount('appreader');
        $author->settings->update(['locale' => $locale]);
        $post = app(PostComposer::class)->compose($author->actor, [
            'body' => 'Un pomeriggio sul lago.',
            'generator' => $generator,
        ]);

        $this->actingAs($author)->get(route('feed.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee($post->body)->assertDontSee('ob-post__generator');
        $detail = $this->get(route('posts.show', $post))->assertOk()->assertDontSee('private-build-123');
        if ($label === null) {
            $detail->assertDontSee('ob-post__generator');

            return;
        }

        $detail->assertSee('<p class="ob-post__generator">'.e($label).'</p>', false);
    }

    public static function labels(): array
    {
        return [
            ['it', ['name' => 'ImagoBook', 'platform' => 'iOS', 'version' => 'private-build-123'], 'Pubblicato tramite ImagoBook (iOS)'],
            ['en', ['name' => 'Example'], 'Published via Example'],
            ['fi', ['name' => '<App>', 'platform' => 'A & B'], 'Julkaistu sovelluksella <App> (A & B)'],
            ['it', ['platform' => 'iOS', 'version' => 'private-build-123'], null],
            ['it', [], null],
        ];
    }

    public function test_generator_follows_hashtags_above_the_actions(): void
    {
        Queue::fake();
        $author = $this->createFullAccount('taggedpost');
        $post = app(PostComposer::class)->compose($author->actor, [
            'body' => 'Test #lake #walk', 'generator' => ['name' => 'ExampleApp'],
        ]);

        $this->get(route('posts.show', $post))->assertOk()->assertSeeInOrder([
            'ob-post__metadata', 'ob-post__hashtags', '#lake', 'ob-post__generator', 'ExampleApp', 'ob-post__actions',
        ]);
    }

    public function test_a_quote_displays_only_its_own_generator(): void
    {
        Queue::fake();
        $author = $this->createFullAccount('appquoter');
        $composer = app(PostComposer::class);
        $original = $composer->compose($author->actor, ['body' => 'Original', 'generator' => ['name' => 'OriginalApp']]);
        $quote = $composer->compose($author->actor, [
            'body' => 'Quote', 'quoted_post_id' => $original->id, 'generator' => ['name' => 'QuoteApp'],
        ]);

        $response = $this->get(route('posts.show', $quote))->assertOk()->assertSee('Original')
            ->assertSee('QuoteApp')->assertDontSee('OriginalApp');
        $this->assertSame(1, substr_count($response->getContent(), 'ob-post__generator'));
    }
}
