<?php

namespace Tests\Feature\Posts;

use App\Application\Services\FollowManager;
use App\Application\Services\PostComposer;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostAttachment;
use App\Federation\Serialization\NoteSerializer;
use App\Infrastructure\Media\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesExifPhoto;
use Tests\TestCase;

class PostControllerTest extends TestCase
{
    use CreatesAccounts, CreatesExifPhoto, RefreshDatabase;

    public function test_web_post_can_have_a_warning_without_a_reason(): void
    {
        $this->actingAs($this->createFullAccount('warningauthor'))->post(route('posts.store'), [
            'body' => 'Photo', 'visibility' => 'public', 'sensitive' => '1', 'content_warning' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $post = Post::sole();
        $this->assertTrue($post->sensitive);
        $this->assertNull($post->content_warning);
        $note = NoteSerializer::forPost($post);
        $this->assertTrue($note['sensitive']);
        $this->assertArrayNotHasKey('summary', $note);
    }

    public function test_web_post_rejects_invalid_warning_settings(): void
    {
        $this->actingAs($this->createFullAccount('warningvalidation'));
        $post = ['body' => 'Photo', 'visibility' => 'public'];
        $this->post(route('posts.store'), $post + ['sensitive' => 'invalid'])
            ->assertSessionHasErrors('sensitive');
        $this->post(route('posts.store'), $post + ['sensitive' => '0', 'content_warning' => 'Spoiler'])
            ->assertSessionHasErrors('content_warning');
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_web_upload_reads_only_technical_tags_on_new_photos_with_consent(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('JPEG metadata requires ext-exif.');
        }
        Storage::fake('public');
        $user = $this->createFullAccount('photographer');
        $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Portrait', 'visibility' => 'public', 'images' => [$this->exifPhoto()],
        ])->assertSessionHasNoErrors();
        $post = Post::sole();
        $this->assertNull($post->media()->sole()->photoExif());
        $user->settings()->update(['share_photo_exif' => true]);
        $post = app(PostComposer::class)->update($user->actor, $post, [
            'body' => 'Portraits', 'images' => [$this->exifPhoto()],
        ]);
        $this->assertNull($post->media[0]->photoExif());
        $this->assertEquals(['make' => 'ABC', 'model' => 'X10', 'iso' => '400', 'fNumber' => 'f/2.8', 'exposureTime' => '1/250'],
            $post->media[1]->photoExif());
    }

    public function test_web_post_accepts_a_static_avif_attachment_when_supported(): void
    {
        if (! function_exists('imageavif') || ! function_exists('imagecreatefromavif')) {
            $this->markTestSkipped('AVIF requires GD support.');
        }

        Storage::fake('public');
        $user = $this->createFullAccount('avifauthor');
        ob_start();
        imageavif(imagecreatetruecolor(500, 1000));
        $file = UploadedFile::fake()->createWithContent('portrait.avif', ob_get_clean());
        $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Portrait',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'images' => [$file],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $post = Post::sole();
        $media = $post->media()->sole();
        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/png', $media->mime_type);
        $this->assertSame([450, 900], [$media->thumbnail->width, $media->thumbnail->height]);
        $attachment = NoteSerializer::forPost($post)['attachment'][0];
        $this->assertSame($media->mime_type, $attachment['mediaType']);
        $this->assertSame($media->url(), $attachment['url']);
        $this->assertNotSame($media->thumbnailUrl(), $attachment['url']);
    }

    #[DataProvider('emailVerificationStates')]
    public function test_an_authenticated_user_can_publish_a_post(bool $verified): void
    {
        $user = $this->createFullAccount('pubblicatore');
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Il mio post dalla richiesta HTTP.',
            'generator' => ['name' => 'Forged'],
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        if (! $verified) {
            $response->assertRedirect(route('verification.notice'));
            $this->assertDatabaseCount('posts', 0);

            return;
        }

        $post = Post::query()->where('body', 'Il mio post dalla richiesta HTTP.')->first();
        $this->assertNotNull($post);
        $response->assertRedirect(route('posts.show', $post));
        $this->assertDatabaseHas('post_generators', [
            'post_id' => $post->id,
            'software' => 'OpenBook',
            'platform' => 'Web',
            'version' => config('openbook.version'),
        ]);
        $this->assertDatabaseHas('posts', [
            'actor_id' => $user->actor->id,
            'body' => 'Il mio post dalla richiesta HTTP.',
        ]);
    }

    #[DataProvider('emailVerificationStates')]
    public function test_an_ajax_post_upload_returns_its_redirect_as_json(bool $verified): void
    {
        $user = $this->createFullAccount('pubblicatoreajax');
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        $response = $this->actingAs($user)->postJson(route('posts.store'), [
            'body' => 'Il mio post caricato via XHR.',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        if (! $verified) {
            $response->assertForbidden()->assertJsonPath('code', 'emailVerificationRequired');
            $this->assertDatabaseCount('posts', 0);

            return;
        }

        $post = Post::query()->where('body', 'Il mio post caricato via XHR.')->sole();
        $response
            ->assertCreated()
            ->assertExactJson(['redirect' => route('posts.show', $post)])
            ->assertSessionHas('status', __('openbook.posts.published'));
    }

    public function test_ajax_validation_errors_are_returned_as_json(): void
    {
        $user = $this->createFullAccount('pubblicatoreajaxerrore');

        $this->actingAs($user)->postJson(route('posts.store'), [
            'body' => '',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_a_guest_cannot_publish_a_post(): void
    {
        $response = $this->post(route('posts.store'), [
            'body' => 'Non dovrebbe funzionare.',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_an_empty_body_is_rejected(): void
    {
        $user = $this->createFullAccount('vuoto');

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'body' => '',
            'visibility' => Post::VISIBILITY_PUBLIC,
        ]);

        $response->assertSessionHasErrors('body');
    }

    public function test_a_public_post_page_is_reachable_by_a_guest(): void
    {
        $author = $this->createFullAccount('visibileatutti');
        $post = $this->publishPost($author, 'Post pubblico visibile a tutti.');

        $this->get(route('posts.show', $post))->assertOk()->assertSee('Post pubblico visibile a tutti.');
    }

    public function test_the_post_back_bar_is_initially_hidden_and_only_in_the_post_detail_header(): void
    {
        $author = $this->createFullAccount('navigazionepost');
        $post = $this->publishPost($author, 'Post con navigazione mobile.');

        foreach ([null, $author] as $viewer) {
            if ($viewer !== null) {
                $this->actingAs($viewer);
            }

            $html = $this->get(route('posts.show', $post))->assertOk()->getContent();
            $this->assertStringContainsString('data-post-back hidden', $html);
            $this->assertStringContainsString('data-post-back-button', $html);
            $this->assertLessThan(strpos($html, '</header>'), strpos($html, 'data-post-back hidden'));
        }

        $this->get(route('feed.index'))->assertOk()->assertDontSee('data-post-back-button', false);
        $this->get(route('posts.edit', $post))->assertOk()->assertDontSee('data-post-back-button', false);
        $this->get(route('posts.likes', $post))->assertOk()->assertDontSee('data-post-back-button', false);
    }

    public function test_a_public_post_exposes_open_graph_metadata(): void
    {
        $author = $this->createFullAccount('anteprima');
        $post = $this->publishPost($author, "Una foto & davvero speciale.\nSeconda riga.");
        $media = Media::query()->create([
            'actor_id' => $author->actor->id,
            'disk' => 'remote',
            'path' => 'remote/preview-photo',
            'remote_url' => 'https://cdn.example/preview.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 0,
            'width' => 1200,
            'height' => 800,
            'alt_text' => 'Una fotografia di prova',
        ]);

        PostAttachment::query()->create([
            'post_id' => $post->id,
            'media_id' => $media->id,
            'position' => 0,
        ]);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<meta property="og:url" content="'.route('posts.show', $post).'">', false)
            ->assertSee('<meta property="og:description" content="Una foto &amp; davvero speciale. Seconda riga.">', false)
            ->assertSee('<meta property="og:image" content="https://cdn.example/preview.jpg">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:height" content="800">', false)
            ->assertSee('<meta property="og:image:alt" content="Una fotografia di prova">', false)
            ->assertDontSee('twitter:card', false);
    }

    public function test_a_non_public_post_does_not_expose_open_graph_metadata(): void
    {
        $author = $this->createFullAccount('anteprivata');
        $post = $this->publishPost($author, 'Testo da non esporre nei metadati.', Post::VISIBILITY_FOLLOWERS);

        $this->actingAs($author)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertDontSee('property="og:', false);
    }

    public function test_a_followers_only_post_is_hidden_from_non_followers(): void
    {
        $author = $this->createFullAccount('privato');
        $post = $this->publishPost($author, 'Solo per i miei follower.', Post::VISIBILITY_FOLLOWERS);

        $stranger = $this->createFullAccount('estraneo');

        $this->actingAs($stranger)->get(route('posts.show', $post))->assertNotFound();
    }

    public function test_a_followers_only_post_is_visible_to_an_accepted_follower(): void
    {
        $author = $this->createFullAccount('privato2');
        $post = $this->publishPost($author, 'Solo per i miei follower.', Post::VISIBILITY_FOLLOWERS);

        $follower = $this->createFullAccount('seguace');
        app(FollowManager::class)->follow($follower->actor, $author->actor);

        $this->actingAs($follower)->get(route('posts.show', $post))->assertOk();
    }

    public function test_only_the_author_can_delete_their_post(): void
    {
        $author = $this->createFullAccount('proprietario');
        $post = $this->publishPost($author, 'Post da eliminare.');

        $post->generator()->create(['software' => 'Example']);
        $stranger = $this->createFullAccount('nonproprietario');

        $this->actingAs($stranger)->delete(route('posts.destroy', $post))->assertForbidden();

        $this->actingAs($author)->delete(route('posts.destroy', $post))->assertRedirect(route('feed.index'));

        $post->refresh();
        $this->assertSame(Post::STATUS_DELETED, $post->status);
        $this->assertNull($post->generator);
        $this->assertSame('', $post->body);
    }

    public function test_uploaded_images_are_rejected_when_the_type_is_not_allowed(): void
    {
        Storage::fake('public');
        $user = $this->createFullAccount('tipofile');

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'Allegato non valido.',
            'visibility' => Post::VISIBILITY_PUBLIC,
            'images' => [UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload')],
        ]);

        $response->assertSessionHasErrors('images.0');
    }

    private function publishPost($author, string $body, string $visibility = Post::VISIBILITY_PUBLIC): Post
    {
        return app(PostComposer::class)->compose($author->actor, [
            'body' => $body,
            'visibility' => $visibility,
        ]);
    }
}
