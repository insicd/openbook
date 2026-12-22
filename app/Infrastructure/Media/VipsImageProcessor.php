<?php

namespace App\Infrastructure\Media;

use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class VipsImageProcessor
{
    private const AVIF = '.avif[Q='.AttachmentImageFormats::AVIF_QUALITY.',keep=icc,bitdepth=10]';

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

            $error = 'codecs';
            $operations = $this->run($binary, ['-l'], 5);
            foreach (['jpegload', 'uhdrload', 'heifload', 'pngload', 'pngsave_target', 'webpload', 'heifsave_target'] as $name) {
                if (! str_contains($operations, "($name)")) {
                    return compact('version', 'error');
                }
            }

            $error = 'avif';
            $sample = $this->run($binary, ['black', self::AVIF, '16', '16', '--bands', '3'], 5);
            $this->dimensions($sample, 'image/avif');
            $this->run($binary, ['avg', 'stdin'], 5, $sample);

            return ['version' => $version, 'error' => null];
        } catch (Throwable) {
            return compact('version', 'error');
        }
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

    /** @return array{string,string,int,int,?array}|null */
    public function convert(string $path, string $mime, int $limit): ?array
    {
        $binary = config('openbook.media.vips_path');
        try {
            $png = $mime === 'image/png';
            $target = $png ? 'image/png' : 'image/avif';
            $contents = $this->run($binary, ['autorot', $path, $png ? '.png[keep=icc]' : self::AVIF]);
            [$width, $height] = $this->dimensions($contents, $target);
            if (max($width, $height) <= $limit) {
                return [$target, $contents, $width, $height, null];
            }

            $preview = $this->run($binary, ['thumbnail', $path, self::PREVIEW, (string) $limit, '--size', 'down']);
            [$w, $h] = $this->dimensions($preview, 'image/avif');
            if (max($w, $h) !== $limit) {
                throw new RuntimeException('Unexpected preview dimensions.');
            }

            return [$target, $contents, $width, $height, [
                'mime' => 'image/avif', 'contents' => $preview, 'width' => $w, 'height' => $h,
            ]];
        } catch (Throwable $exception) {
            // Process exceptions can include paths, metadata and binary output.
            logger()->warning('libvips conversion failed, retrying with GD.', ['mime' => $mime, 'error' => $exception::class]);

            return null;
        }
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
