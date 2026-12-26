<?php

namespace Tests\Feature\Posts;

use App\Domain\Posts\Post;
use App\Infrastructure\Media\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

/**
 * Le immagini di un post mostrano nel markup la miniatura (piu' leggera) ma
 * portano con se' l'URL dell'originale a piena risoluzione, cosi' il
 * lightbox (public/assets/js/lightbox.js) puo' aprirlo al click senza dover
 * fare un'altra richiesta al server. Vedi {@see Media::thumbnailUrl()}.
 */
class PostImageLightboxTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    public function test_a_post_image_links_to_its_full_resolution_original(): void
    {
        Storage::fake('public');
        $user = $this->createFullAccount('fotografo');

        $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Un post con foto in alta risoluzione.',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'images' => [UploadedFile::fake()->image('panorama.jpg', 1600, 1200)],
        ]);

        $media = Media::query()->firstOrFail();
        $this->assertNotSame($media->url(), $media->thumbnailUrl(), 'expected an actual thumbnail to be generated for a large image');

        $post = Post::query()->firstOrFail();
        $response = $this->get(route('posts.show', $post));

        $response->assertOk();
        $response->assertSee('<ob-gallery data-size="900"', false);
        $response->assertDontSee('class="ob-gallery__controls"', false);
        $response->assertSee('data-lightbox-trigger', false);
        $response->assertSee('src="'.$media->thumbnailUrl().'"', false);
        $response->assertSee('data-full-src="'.$media->url().'"', false);
    }

    public function test_album_preserves_photo_order_and_alt_text_and_leaves_embeds_compact(): void
    {
        Storage::fake('public');
        $user = $this->createFullAccount('album');
        $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Album',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'images' => [
                UploadedFile::fake()->image('wide.jpg', 1200, 400),
                UploadedFile::fake()->image('tall.jpg', 400, 1200),
            ],
            'alt_texts' => ['Wide landscape', 'Tall portrait'],
        ])->assertSessionHasNoErrors();

        $post = Post::sole();
        foreach (['posts.show' => [$post], 'feed.index' => []] as $route => $params) {
            $this->get(route($route, $params), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSeeInOrder([
                '<ob-gallery', 'alt="Wide landscape"', 'width="1200" height="400"',
                'alt="Tall portrait"', 'width="400" height="1200"', 'class="ob-gallery__controls"',
            ], false);
        }

        $this->view('posts._card', ['post' => $post, 'embed' => true])
            ->assertDontSee('<ob-gallery', false)
            ->assertSee('alt="Tall portrait"', false);

        $this->post(route('posts.store'), [
            'body' => 'Quoted album',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'quoted_post_id' => $post->id,
        ])->assertSessionHasNoErrors();
        $quote = Post::where('quoted_post_id', $post->id)->sole();
        $this->get(route('posts.show', $quote))->assertOk()->assertSeeInOrder([
            'class="ob-post__quote"', '<ob-gallery', 'alt="Wide landscape"',
            'alt="Tall portrait"', 'class="ob-gallery__controls"',
        ], false);
    }

    public function test_photo_errors_and_retry_are_localized_without_fallback(): void
    {
        foreach ([
            'it' => ['Immagine non disponibile', 'Riprova'],
            'en' => ['Image unavailable', 'Try again'],
            'fi' => ['Kuva ei ole saatavilla', 'Yritä uudelleen'],
        ] as $locale => [$message, $retry]) {
            app()->setLocale($locale);
            $this->assertTrue(app('translator')->hasForLocale('openbook.lightbox.unavailable', $locale));
            $this->assertTrue(app('translator')->hasForLocale('openbook.lightbox.retry', $locale));
            $this->view('media._lightbox')->assertSee($message)->assertSee($retry);
        }
    }

    public function test_the_lightbox_markup_is_present_on_every_page_including_for_guests(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('id="ob-lightbox"', false);
        $response->assertSee('assets/js/lightbox.js', false);
    }
}
