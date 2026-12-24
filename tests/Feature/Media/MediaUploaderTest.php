<?php

namespace Tests\Feature\Media;

use App\Infrastructure\Media\MediaUploader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class MediaUploaderTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    private const CORNER_COLORS = [0xE02020, 0x20E020, 0x2020E0, 0xE0E020];

    public function test_it_stores_a_valid_image_with_a_random_name(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploader1');

        $file = UploadedFile::fake()->image('originale.jpg', 800, 600);

        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertNotSame('originale.jpg', basename($media->path));
        $this->assertSame('originale.jpg', $media->original_name);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_it_accepts_a_tiled_avif_from_apple_image_io(): void
    {
        if (! function_exists('imagecreatefromavif')) {
            $this->markTestSkipped('AVIF requires GD with AVIF support.');
        }

        Storage::fake('public');
        $author = $this->createFullAccount('appleavif');
        $file = new UploadedFile(base_path('tests/Fixtures/Media/apple-grid.avif'), 'test.avif', test: true);

        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/png', $media->mime_type);
        $this->assertSame([1536, 1152], [$media->width, $media->height]);
        $this->assertSame([900, 675], [$media->thumbnail->width, $media->thumbnail->height]);
    }

    public function test_it_rejects_an_undecodable_avif(): void
    {
        $author = $this->createFullAccount('badavif');
        $file = UploadedFile::fake()->createWithContent('bad.avif', 'invalid')->mimeType('image/avif');

        $this->expectException(InvalidArgumentException::class);
        app(MediaUploader::class)->store($file, $author->actor);
    }

    public function test_it_rejects_a_file_with_a_disallowed_mime_type(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploader2');

        $file = UploadedFile::fake()->create('script.php', 5, 'application/x-httpd-php');

        $this->expectException(InvalidArgumentException::class);
        app(MediaUploader::class)->store($file, $author->actor);
    }

    public function test_it_rejects_a_file_larger_than_the_configured_limit(): void
    {
        Storage::fake('public');
        config(['openbook.media.max_size_kb' => 100]);
        $author = $this->createFullAccount('uploader3');

        $file = UploadedFile::fake()->create('grande.jpg', 200, 'image/jpeg');

        $this->expectException(InvalidArgumentException::class);
        app(MediaUploader::class)->store($file, $author->actor);
    }

    public function test_it_retries_with_gd_when_vips_disappears(): void
    {
        Storage::fake('public');
        config(['openbook.media.vips_enabled' => true, 'openbook.media.vips_path' => '/missing/vips']);
        $author = $this->createFullAccount('vipsfallback');
        $file = UploadedFile::fake()->image('photo.jpg', 1200, 600);
        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/jpeg', $media->mime_type);
        $this->assertSame(900, $media->thumbnail->width);
        Storage::disk('public')->assertExists([$media->path, $media->thumbnail->path]);
    }

    public function test_failed_optional_avif_keeps_the_completed_jpeg_instead_of_retrying_with_gd(): void
    {
        Storage::fake('public');
        $binary = Storage::disk('public')->path('vips');
        file_put_contents($binary.'header', "#!/bin/sh\necho uhdrload\n");
        file_put_contents($binary, <<<'SH'
            #!/bin/sh
            case "$3" in
                .jpg*) cat "$2"; printf 'completed-jpeg' ;;
                .avif*) exit 1 ;;
            esac
            SH);
        chmod($binary.'header', 0700);
        chmod($binary, 0700);
        config(['openbook.media.vips_enabled' => true, 'openbook.media.vips_path' => $binary]);
        $actor = $this->createFullAccount('vipshdrfallback')->actor;
        $media = app(MediaUploader::class)->store(UploadedFile::fake()->image('photo.jpg', 320, 240), $actor);

        $this->assertStringEndsWith('completed-jpeg', Storage::disk('public')->get($media->path));
        $this->assertSame('image/jpeg', $media->clientMimeType());
        $this->assertSame($media->url(), $media->clientUrl());
        $this->assertEmpty($media->variants);
    }

    public function test_it_discards_the_vips_primary_if_the_preview_fails(): void
    {
        Storage::fake('public');
        $binary = Storage::disk('public')->path('vips');
        file_put_contents($binary, <<<'SH'
            #!/bin/sh
            if [ "$1" = autorot ]; then
                cat "$2"
                printf 'discard-this-output'
                exit 0
            fi
            printf '%s' "$3" > "$0.preview"
            exit 1
            SH);
        chmod($binary, 0700);
        config(['openbook.media.vips_enabled' => true, 'openbook.media.vips_path' => $binary]);
        $author = $this->createFullAccount('vipspreview');
        $file = UploadedFile::fake()->image('photo.png', 1200, 600);
        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertSame('.avif[Q=80,keep=icc,bitdepth=10]', file_get_contents($binary.'.preview'));
        $this->assertStringNotContainsString('discard-this-output', Storage::disk('public')->get($media->path));
        $this->assertSame(900, $media->thumbnail->width);
    }

    public function test_it_generates_a_thumbnail_for_large_images(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploader4');

        $file = UploadedFile::fake()->image('grande.jpg', 1600, 1200);

        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertNotNull($media->thumbnail);
        Storage::disk('public')->assertExists($media->thumbnail->path);
    }

    #[DataProvider('imageFormats')]
    public function test_primary_and_thumbnail_are_encoded_independently(string $extension): void
    {
        if (! function_exists('image'.$extension) || ! function_exists('imagecreatefrom'.$extension)) {
            $this->markTestSkipped("GD cannot create a $extension fixture.");
        }

        Storage::fake('public');
        $author = $this->createFullAccount('imageformat');
        $source = imagecreatetruecolor(902, 320);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefilledrectangle($source, 0, 0, 320, 319, imagecolorallocatealpha($source, 32, 63, 180, 90));
        ob_start();
        ('image'.$extension)($source);
        $file = UploadedFile::fake()->createWithContent('source.'.$extension, ob_get_clean());
        $media = app(MediaUploader::class)->store($file, $author->actor);
        $avif = function_exists('imageavif');
        $primary = $extension === 'png' || ! function_exists('imagewebp') ? 'png' : 'webp';
        $preview = $avif ? 'avif' : (function_exists('imagewebp') ? 'webp' : 'png');
        $this->assertSame('image/'.$primary, $media->mime_type);
        $this->assertSame('source.'.$extension, $media->original_name);
        $this->assertSame(900, $media->thumbnail->width);
        foreach ([[$media, $primary], [$media->thumbnail, $preview]] as [$variant, $format]) {
            $bytes = Storage::disk('public')->get($variant->path);
            $this->assertStringEndsWith('.'.$format, $variant->path);
            $this->assertSame('image/'.$format, getimagesizefromstring($bytes)['mime']);
            $decoded = imagecreatefromstring($bytes);
            $this->assertEqualsWithDelta(90, imagecolorat($decoded, 12, 12) >> 24, 2);
            if ($format === 'png' && $extension === 'png' && $variant === $media) {
                $this->assertSame(imagecolorat($source, 12, 12), imagecolorat($decoded, 12, 12));
            }
        }
    }

    public static function imageFormats(): array
    {
        return [['png'], ['webp'], ['avif']];
    }

    #[DataProvider('jpegOrientations')]
    public function test_it_applies_jpeg_orientation_to_the_primary_and_thumbnail(int $orientation, array $corners): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('orientationauthor');
        $file = UploadedFile::fake()->createWithContent('photo.jpg', $this->orientedJpeg($orientation));
        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/jpeg', $media->mime_type);
        $portrait = $orientation >= 5 && $orientation <= 8;
        $dimensions = $portrait ? [[500, 1000], [450, 900]] : [[1000, 500], [900, 450]];
        foreach ([$media, $media->thumbnail] as $index => $variant) {
            $this->assertNotNull($variant);
            [$width, $height] = $dimensions[$index];
            $this->assertSame([$width, $height], [$variant->width, $variant->height]);

            $encoded = Storage::disk('public')->get($variant->path);
            $this->assertStringNotContainsString("Exif\0\0", $encoded);
            $image = imagecreatefromstring($encoded);
            $this->assertNotFalse($image);
            $this->assertSame([$width, $height], [imagesx($image), imagesy($image)]);

            foreach ($corners as $i => $corner) {
                $x = $i % 2 === 0 ? intdiv($width, 4) : intdiv(3 * $width, 4);
                $y = $i < 2 ? intdiv($height, 4) : intdiv(3 * $height, 4);
                $actual = imagecolorat($image, $x, $y);
                $expected = self::CORNER_COLORS[$corner];
                foreach ([16, 8, 0] as $shift) {
                    $this->assertEqualsWithDelta(($expected >> $shift) & 0xFF, ($actual >> $shift) & 0xFF, 8);
                }
            }
        }
    }

    public static function jpegOrientations(): array
    {
        return [
            'unchanged' => [1, [0, 1, 2, 3]],
            'horizontal mirror' => [2, [1, 0, 3, 2]],
            'rotate 180' => [3, [3, 2, 1, 0]],
            'vertical mirror' => [4, [2, 3, 0, 1]],
            'transpose' => [5, [0, 2, 1, 3]],
            'rotate clockwise' => [6, [2, 0, 3, 1]],
            'transverse' => [7, [3, 1, 2, 0]],
            'rotate counterclockwise' => [8, [1, 3, 0, 2]],
            'out of range' => [9, [0, 1, 2, 3]],
        ];
    }

    private function orientedJpeg(int $orientation): string
    {
        $image = imagecreatetruecolor(1000, 500);
        foreach (self::CORNER_COLORS as $i => $color) {
            $x = $i % 2 * 500;
            $y = intdiv($i, 2) * 250;
            imagefilledrectangle($image, $x, $y, $x + 499, $y + 249, $color);
        }
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();

        // Exercise both TIFF byte orders and an unrelated APP1 segment before EXIF.
        $tiff = $orientation % 2 === 0
            ? 'II'.pack('vVvvvVv', 42, 8, 1, 0x0112, 3, 1, $orientation)
            : 'MM'.pack('nNnnnNn', 42, 8, 1, 0x0112, 3, 1, $orientation);
        $exif = "Exif\0\0".$tiff."\0\0\0\0\0\0";
        $xmp = "http://ns.adobe.com/xap/1.0/\0<xmp/>";

        return substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($xmp) + 2).$xmp
            ."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    public function test_it_does_not_generate_a_thumbnail_for_small_images(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploader5');

        $file = UploadedFile::fake()->image('piccola.jpg', 900, 600);

        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertNull($media->thumbnail);
    }

    public function test_it_preserves_animated_gif_bytes_without_thumbnail(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploadergif');

        $gifBytes = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $file = UploadedFile::fake()->createWithContent('anim.gif', $gifBytes, 'image/gif');

        $media = app(MediaUploader::class)->store($file, $author->actor);

        $this->assertSame('image/gif', $media->mime_type);
        $this->assertNull($media->thumbnail);
        $this->assertSame($gifBytes, Storage::disk('public')->get($media->path));
        $this->assertSame($media->url(), $media->displayUrl());
    }

    public function test_it_stores_a_valid_audio_file_with_a_random_name(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('audiouploader');

        $file = UploadedFile::fake()->create('clip.mp3', 100, 'audio/mpeg');

        $media = app(MediaUploader::class)->store($file, $author->actor, 'Brano demo');

        $this->assertNotSame('clip.mp3', basename($media->path));
        $this->assertSame('clip.mp3', $media->original_name);
        $this->assertSame('audio/mpeg', $media->mime_type);
        $this->assertTrue($media->isAudio());
        $this->assertSame('Brano demo', $media->alt_text);
        $this->assertNull($media->width);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_it_makes_the_uploaded_directory_traversable_even_with_a_restrictive_umask(): void
    {
        Storage::fake('public');
        $author = $this->createFullAccount('uploader6');
        $previousUmask = umask(0077);

        try {
            $media = app(MediaUploader::class)->store(UploadedFile::fake()->image('originale.jpg', 800, 600), $author->actor);
        } finally {
            umask($previousUmask);
        }

        $directoryMode = fileperms(dirname(Storage::disk('public')->path($media->path))) & 0777;
        $fileMode = fileperms(Storage::disk('public')->path($media->path)) & 0777;

        $this->assertSame(0755, $directoryMode);
        $this->assertSame(0644, $fileMode);
    }
}
