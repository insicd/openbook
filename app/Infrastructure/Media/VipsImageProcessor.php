<?php

namespace App\Infrastructure\Media;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Throwable;

final class VipsImageProcessor
{
    private const WEBP = '.webp[Q='.AttachmentImageFormats::WEBP_QUALITY.',keep=icc]';

    private const HDR_QUALITY = 90;

    private const ULTRA_HDR = '.jpg[Q='.self::HDR_QUALITY.',keep=icc]';

    private const HDR_AVIF = '.avif[Q='.self::HDR_QUALITY.',keep=icc,bitdepth=10]';

    private const PREVIEW = '.avif[Q='.AttachmentImageFormats::AVIF_THUMBNAIL_QUALITY.',keep=icc,bitdepth=10]';

    /** @return array{version:?string,error:?string} */
    public function inspect(string $binary): array
    {
        $version = null;
        $error = 'binary';
        try {
            $output = $this->run($binary, ['--version'], 5);
            if (! preg_match('/^vips-(\d+\.\d+\.\d+)/', $output, $matches)) {
                return compact('version', 'error');
            }
            $version = $matches[1];
            if (version_compare($version, '8.19.0', '<')) {
                return ['version' => $version, 'error' => 'version'];
            }

            $this->run($binary.'header', ['--version'], 5);
            $error = 'codecs';
            $operations = $this->run($binary, ['-l'], 5);
            foreach ([
                'jpegload', 'uhdrload', 'heifload', 'pngload', 'webpload',
                'pngsave_target', 'webpsave_target', 'heifsave_target', 'jpegsave_target', 'uhdrsave_target', 'UHDR2scRGB',
            ] as $name) {
                if (! str_contains($operations, "($name)")) {
                    return compact('version', 'error');
                }
            }

            $error = 'avif';
            $sample = $this->run($binary, ['black', self::PREVIEW, '16', '16', '--bands', '3'], 5);
            $this->dimensions($sample, 'image/avif');
            $this->run($binary, ['avg', 'stdin'], 5, $sample);

            return ['version' => $version, 'error' => null];
        } catch (Throwable) {
            return compact('version', 'error');
        }
    }

    /** Extract a TIFF block from other image containers without decoding the pixels. */
    public function readExif(string $path): ?string
    {
        try {
            $encoded = $this->run(config('openbook.media.vips_path').'header', ['-f', 'exif-data', $path], 5);
        } catch (Throwable) {
            return null;
        }

        if (strlen($encoded) > 1024 * 1024) {
            return null;
        }
        $bytes = base64_decode($encoded, true);

        if ($bytes === false) {
            return null;
        }

        // PNG eXIf contains bare TIFF data. Other containers can prefix it with Exif.
        if (str_starts_with($bytes, "Exif\0\0")) {
            $bytes = substr($bytes, 6);
        }

        return str_starts_with($bytes, "II*\0") || str_starts_with($bytes, "MM\0*") ? $bytes : null;
    }

    /** @return array{int, int}|null */
    public function readDimensions(string $path): ?array
    {
        try {
            $header = $this->run(config('openbook.media.vips_path').'header', [$path], 5);
            if (preg_match('/: ([1-9]\d*)x([1-9]\d*) /', $header, $size)) {
                return [(int) $size[1], (int) $size[2]];
            }
        } catch (Throwable) {
            // The caller can still try GD if vipsheader is missing.
        }

        return null;
    }

    /** @return array{string,string,int,int,array}|null */
    public function convert(string $path, string $mime, int $limit): ?array
    {
        $binary = config('openbook.media.vips_path');
        $linear = null;
        try {
            [$target, $options] = $this->primaryFormat($binary, $path, $mime);
            if ($target === 'image/jpeg' && $mime === 'image/jpeg' && JpegExifOrientation::read($path) !== 1) {
                // autorot moves pixels but leaves the embedded gain map unrotated.
                $linear = (new Filesystem)->tempnam(sys_get_temp_dir(), 'ob-hdr-', '.v');
                $this->run($binary, ['UHDR2scRGB', $path, $linear]);
                $path = $linear;
                $options = self::ULTRA_HDR;
            }

            $contents = $this->run($binary, ['autorot', $path, $options]);
            [$width, $height] = $this->dimensions($contents, $target);
            $variants = $target === 'image/jpeg' ? $this->hdrVariants($binary, $path, $width, $height) : [];
            if (max($width, $height) <= $limit) {
                return [$target, $contents, $width, $height, $variants];
            }

            $preview = $this->run($binary, ['thumbnail', $path, self::PREVIEW, (string) $limit, '--size', 'down']);
            [$w, $h] = $this->dimensions($preview, 'image/avif');
            if (max($w, $h) !== $limit) {
                throw new RuntimeException('Unexpected preview dimensions.');
            }

            $variants[MediaVariant::TYPE_THUMBNAIL] = [
                'mime' => 'image/avif', 'contents' => $preview, 'width' => $w, 'height' => $h,
            ];

            return [$target, $contents, $width, $height, $variants];
        } catch (Throwable $exception) {
            // Process exceptions can include paths, metadata and binary output.
            logger()->warning('libvips conversion failed, retrying with GD.', ['mime' => $mime, 'error' => $exception::class]);

            return null;
        } finally {
            if ($linear !== null) {
                @unlink($linear);
            }
        }
    }

    /** @return array<string, array{mime:string,contents:string,width:int,height:int}> */
    private function hdrVariants(string $binary, string $path, int $width, int $height): array
    {
        try {
            $contents = $this->run($binary, ['autorot', $path, self::HDR_AVIF]);
            if ($this->dimensions($contents, 'image/avif') !== [$width, $height]) {
                throw new RuntimeException('Unexpected HDR dimensions.');
            }
        } catch (Throwable $exception) {
            // The Ultra HDR JPEG is already usable. Retrying with GD would lose its gain map.
            logger()->warning('HDR AVIF unavailable, keeping Ultra HDR JPEG.', ['error' => $exception::class]);

            return [];
        }

        return [MediaVariant::TYPE_HDR => [
            'mime' => 'image/avif', 'contents' => $contents, 'width' => $width, 'height' => $height,
        ]];
    }

    /** @return array{string, string} */
    private function primaryFormat(string $binary, string $path, string $mime): array
    {
        if ($mime === 'image/png') {
            return ['image/png', '.png[keep=icc]'];
        }

        if ($mime === 'image/jpeg' && trim($this->run($binary.'header', ['-f', 'vips-loader', $path], 5)) === 'uhdrload') {
            return ['image/jpeg', '.jpg[Q='.self::HDR_QUALITY.',keep=icc:gainmap]'];
        }

        if ($mime === 'image/avif' && $this->isOpaqueHdrAvif($this->run($binary.'header', ['-a', $path], 5))) {
            return ['image/jpeg', self::ULTRA_HDR];
        }

        return ['image/webp', self::WEBP];
    }

    private function isOpaqueHdrAvif(string $header): bool
    {
        // JPEG cannot carry alpha. Bit depth alone does not identify HDR.
        return preg_match('/^bands: 3$/m', $header)
            && preg_match('/^(gainmap-data: |cicp-transfer-characteristics: (16|18)$)/m', $header);
    }

    private function run(string $binary, array $args, int $timeout = 30, ?string $input = null): string
    {
        $process = new Process([$binary, ...$args]);
        $process->setTimeout($timeout);
        $process->setInput($input);

        return $process->mustRun()->getOutput();
    }

    /** @return array{int, int} */
    private function dimensions(string $bytes, string $mime): array
    {
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size['mime'] !== $mime || ($mime === 'image/avif' && ($size['bits'] ?? null) !== 10)) {
            throw new RuntimeException('Invalid libvips output.');
        }

        return [$size[0], $size[1]];
    }
}
