<?php

namespace Tests\Feature\Media;

use App\Federation\Actors\Actor;
use App\Infrastructure\Media\AttachmentImageFormats;
use App\Infrastructure\Media\MediaUploader;
use App\Infrastructure\Media\MediaVariant;
use App\Infrastructure\Media\UploadedPhotoExif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesExifPhoto;
use Tests\TestCase;

class VipsImageProcessorTest extends TestCase
{
    use CreatesAccounts, CreatesExifPhoto, RefreshDatabase;

    private Actor $actor;

    private MediaUploader $fixtureUploader;

    protected function setUp(): void
    {
        parent::setUp();
        if (! getenv('OPENBOOK_TEST_VIPS')) {
            $this->markTestSkipped('Set OPENBOOK_TEST_VIPS=1 to run libvips integration tests.');
        }

        $binary = (new ExecutableFinder)->find('vips');
        $this->assertNotNull($binary);
        Storage::fake('public');
        $this->actor = $this->createFullAccount('photoauthor')->actor;
        // The 800px fixtures need a smaller limit to exercise preview generation.
        $this->fixtureUploader = new MediaUploader(previewSize: 640);
        config(['openbook.media.vips_enabled' => true, 'openbook.media.vips_path' => $binary]);
        AttachmentImageFormats::refreshUploadTypes();
    }

    public function test_camera_details_can_be_read_from_other_image_containers_before_conversion(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('Reading camera details requires ext-exif.');
        }
        $this->actor->user->settings()->update(['share_photo_exif' => true]);
        $jpeg = $this->exifPhoto();
        foreach (['webp', 'png', 'avif'] as $extension) {
            $convert = new Process([config('openbook.media.vips_path'), 'copy', $jpeg->getPathname(), '.'.$extension]);
            $file = UploadedFile::fake()->createWithContent('camera.'.$extension, $convert->mustRun()->getOutput());
            $fields = UploadedPhotoExif::collect($this->actor, [$file]);
            $this->assertSame('X10', $fields[0]['model'] ?? null, $extension);
        }
    }

    public function test_pq_and_hlg_become_ultra_hdr_jpegs_and_survive_reupload(): void
    {
        $disk = Storage::disk('public');
        foreach (['pq' => '16', 'hlg' => '18'] as $type => $transfer) {
            $media = $this->fixtureUploader->store($this->fixture($type), $this->actor);
            $this->assertSame('image/jpeg', $media->mime_type);
            $this->assertSame('uhdrload', $this->field($media->path, 'vips-loader'));
            $hdr = $media->variants->sole('type', MediaVariant::TYPE_HDR);
            $this->assertSame([800, 400], [$hdr->width, $hdr->height]);
            $this->assertSame('10', $this->field($hdr->path, 'bits-per-sample'));
            $this->assertSame($transfer, $this->field($hdr->path, 'cicp-transfer-characteristics'));
            $this->assertSame($disk->url($hdr->path), $media->clientUrl());
            $this->assertSame($transfer, $this->field($media->thumbnail->path, 'cicp-transfer-characteristics'));
            $this->assertSame('image/jpeg', getimagesizefromstring($disk->get($media->path))['mime']);
            $jpeg = new UploadedFile($disk->path($media->path), 'photo.jpg', test: true);
            $again = $this->fixtureUploader->store($jpeg, $this->actor);
            $avif = $again->variants->sole('type', MediaVariant::TYPE_HDR);
            $this->assertSame('16', $this->field($avif->path, 'cicp-transfer-characteristics'));
            $this->assertSame('uhdrload', $this->field($again->path, 'vips-loader'));
        }
    }

    public function test_the_gain_map_rotates_with_the_image(): void
    {
        $disk = Storage::disk('public');
        // Add an EXIF quarter turn to the generated 800x400 Ultra HDR JPEG.
        $bytes = $disk->get($this->fixtureUploader->store($this->fixture('pq'), $this->actor)->path);
        $exif = "Exif\0\0II".pack('vVvvvVV', 42, 8, 1, 0x0112, 3, 1, 6).pack('V', 0);
        $rotated = substr($bytes, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($bytes, 2);
        $portrait = $this->fixtureUploader->store(UploadedFile::fake()->createWithContent('portrait.jpg', $rotated), $this->actor);
        $this->assertSame([400, 800], [$portrait->width, $portrait->height]);
        $this->assertSame('uhdrload', $this->field($portrait->path, 'vips-loader'));
        $hdr = $portrait->variants->sole('type', MediaVariant::TYPE_HDR);
        $this->assertSame([400, 800], [$hdr->width, $hdr->height]);
        $this->assertSame('16', $this->field($hdr->path, 'cicp-transfer-characteristics'));
        $encoded = $disk->get($portrait->path);
        $this->assertStringNotContainsString("Exif\0\0", $encoded);
        $gainMap = substr($encoded, strrpos($encoded, "\xff\xd8"));
        $this->assertSame([200, 400], array_slice(getimagesizefromstring($gainMap), 0, 2));
        $this->assertSame([320, 640], [$portrait->thumbnail->width, $portrait->thumbnail->height]);
    }

    public function test_small_hdr_photos_use_the_full_avif_as_their_preview(): void
    {
        $small = new Process([config('openbook.media.vips_path'), 'thumbnail', $this->fixture('pq')->getRealPath(), '.avif[bitdepth=10]', '320']);
        $upload = UploadedFile::fake()->createWithContent('small.avif', $small->mustRun()->getOutput());
        $media = app(MediaUploader::class)->store($upload, $this->actor);
        $this->assertNull($media->thumbnail);
        $this->assertSame('image/avif', $media->clientMimeType());
        $this->assertSame($media->clientUrl(), $media->thumbnailUrl());
        $this->assertNotSame($media->url(), $media->clientUrl());
    }

    public function test_rollback_removes_both_full_size_files_and_thumbnail(): void
    {
        DB::beginTransaction();
        try {
            $media = $this->fixtureUploader->store($this->fixture('pq'), $this->actor);
            $this->assertCount(3, $media->storedFiles());
        } finally {
            DB::rollBack();
        }

        Storage::disk('public')->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('media_variants', 0);
    }

    public function test_transparency_takes_priority_over_hdr(): void
    {
        $alpha = app(MediaUploader::class)->store($this->fixture('alpha'), $this->actor);
        $this->assertSame('image/webp', $alpha->mime_type);
        $this->assertSame('4', $this->field($alpha->path, 'bands'));
    }

    public function test_ten_bit_sdr_and_standard_images_keep_independent_preview_formats(): void
    {
        $disk = Storage::disk('public');
        foreach ([
            $this->fixture('sdr'),
            new UploadedFile(base_path('tests/Fixtures/Media/apple-grid.avif'), 'apple.avif', test: true),
            UploadedFile::fake()->image('photo.jpg', 800, 600),
            UploadedFile::fake()->image('photo.webp', 800, 600),
            UploadedFile::fake()->image('photo.png', 800, 600),
        ] as $file) {
            $media = $this->fixtureUploader->store($file, $this->actor);
            $this->assertCount(1, $media->variants);
            $this->assertSame($media->url(), $media->clientUrl());
            $primary = getimagesizefromstring($disk->get($media->path));
            if ($file->getMimeType() === 'image/png') {
                $this->assertSame('image/png', $primary['mime']);
            } else {
                $this->assertSame('image/webp', $primary['mime']);
            }
            $preview = getimagesizefromstring($disk->get($media->thumbnail->path));
            $this->assertSame(['image/avif', 10, 640], [$preview['mime'], $preview['bits'], $preview[0]]);
            $this->assertSame((int) round(640 * $primary[1] / $primary[0]), $preview[1]);
        }
    }

    public function test_default_preview_matches_the_gallery_limit(): void
    {
        $media = app(MediaUploader::class)->store(UploadedFile::fake()->image('wide.jpg', 1200, 800), $this->actor);
        $this->assertSame([900, 600], [$media->thumbnail->width, $media->thumbnail->height]);
        $this->assertStringEndsWith('.avif', $media->thumbnail->path);
    }

    private function fixture(string $type): UploadedFile
    {
        return new UploadedFile(base_path("tests/Fixtures/Media/10bit-{$type}.avif"), 'photo.avif', test: true);
    }

    private function field(string $path, string $name): string
    {
        $process = new Process([config('openbook.media.vips_path').'header', '-f', $name, Storage::disk('public')->path($path)]);

        return trim($process->mustRun()->getOutput());
    }
}
