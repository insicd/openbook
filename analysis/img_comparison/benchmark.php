<?php

// Run from the repository with PHP CLI and GD. No Laravel bootstrap or database.
require_once __DIR__.'/../../app/Infrastructure/Media/Concerns/ManipulatesImagesWithGd.php';

use App\Infrastructure\Media\Concerns\ManipulatesImagesWithGd;

chdir(__DIR__);
if (! extension_loaded('gd') || ! (gd_info()['AVIF Support'] ?? false) || ! (gd_info()['WebP Support'] ?? false)) {
    throw new RuntimeException('Servono PHP con GD, WebP e AVIF.');
}

$gd = new class
{
    use ManipulatesImagesWithGd {
        resizeImage as public resize;
    }
};

function encode(GdImage $image, string $format, int $quality): string
{
    ob_start();
    $ok = match ($format) {
        'png' => imagepng($image),
        'jpg' => imagejpeg($image, null, $quality),
        'webp' => imagewebp($image, null, $quality),
        'avif' => imageavif($image, null, $quality),
    };
    $bytes = ob_get_clean();
    if (! $ok || ! $bytes) {
        throw new RuntimeException("Codifica fallita per $format");
    }

    return $bytes;
}

// Mean luminance SSIM over non-overlapping 8x8 windows, population moments.
function similarity(GdImage $original, GdImage $decoded): float
{
    $luma = static fn (int $rgb) => 0.299 * (($rgb >> 16) & 255) + 0.587 * (($rgb >> 8) & 255) + 0.114 * ($rgb & 255);
    $sum = $blocks = 0;
    for ($y = 0; $y + 8 <= imagesy($original); $y += 8) {
        for ($x = 0; $x + 8 <= imagesx($original); $x += 8) {
            $a = $b = $aa = $bb = $ab = 0;
            for ($j = $y; $j < $y + 8; $j++) {
                for ($i = $x; $i < $x + 8; $i++) {
                    $u = $luma(imagecolorat($original, $i, $j));
                    $v = $luma(imagecolorat($decoded, $i, $j));
                    $a += $u;
                    $b += $v;
                    $aa += $u * $u;
                    $bb += $v * $v;
                    $ab += $u * $v;
                }
            }
            $a /= 64;
            $b /= 64;
            $sum += (2 * $a * $b + 6.5025) * (2 * ($ab / 64 - $a * $b) + 58.5225)
                / (($a * $a + $b * $b + 6.5025) * (($aa + $bb) / 64 - $a * $a - $b * $b + 58.5225));
            $blocks++;
        }
    }

    return $sum / $blocks;
}

$qualities = ['png' => [-1], 'jpg' => [88], 'webp' => [80, 88, 91], 'avif' => [50, 60, 70, 80, 84]];
$limits = [];
$results = [];
foreach (['gull' => 'Seagull.png', 'lake' => 'lake.jpg', 'portrait' => 'einstein.jpg'] as $scene => $file) {
    $source = $scene === 'gull' ? imagecreatefrompng($file) : imagecreatefromjpeg($file);
    $ratio = 640 / max(imagesx($source), imagesy($source));
    $width = (int) round(imagesx($source) * $ratio);
    $height = (int) round(imagesy($source) * $ratio);
    $thumb = $gd->resize($source, imagesx($source), imagesy($source), $width, $height, getimagesize($file)['mime']);
    unset($source);
    if (! is_dir($scene)) {
        mkdir($scene);
    }
    $budget = strlen(encode($thumb, 'jpg', 88));
    $cases = [];
    foreach ($qualities as $format => $levels) {
        if (in_array($format, ['webp', 'avif'], true)) {
            // Search separately from the timed runs, without assuming monotonic size.
            $nextBytes = null;
            for ($q = 100; $q >= 0; $q--) {
                $size = strlen(encode($thumb, $format, $q));
                if ($size <= $budget) {
                    $limits[$scene][$format] = ['quality' => $q, 'next_bytes' => $nextBytes];
                    $levels[] = $q;
                    break;
                }
                $nextBytes = $size;
            }
        }
        sort($levels);
        foreach (array_unique($levels) as $level) {
            $cases[] = [$format, $level];
        }
    }

    $times = [];
    // One warm-up, then rotate the first codec each round.
    for ($round = 0; $round <= 21; $round++) {
        foreach (array_keys($cases) as $index) {
            [$format, $q] = $cases[($index + 21 - $round) % count($cases)];
            $name = $format === 'png' ? 'PNG' : strtoupper($format).' '.$q;
            $start = hrtime(true);
            $bytes = encode($thumb, $format, $q);
            $ms = (hrtime(true) - $start) / 1e6;
            if ($round > 0) {
                $times[$name][] = round($ms, 3);
            }
            if ($round !== 21) {
                continue;
            }
            $path = $scene.'/'.($format === 'png' ? 'reference' : $format.'-'.$q).'.'.$format;
            if (file_put_contents($path, $bytes) !== strlen($bytes)) {
                throw new RuntimeException($path);
            }
            $decoded = imagecreatefromstring($bytes);
            if (! $decoded || imagesx($decoded) !== $width || imagesy($decoded) !== $height) {
                throw new RuntimeException("Decodifica fallita per $path");
            }
            $samples = $times[$name];
            sort($samples);
            $results[$scene][$name] = [
                'file' => $path, 'bytes' => strlen($bytes), 'median_ms' => $samples[10],
                'ssim' => round(similarity($thumb, $decoded), 5), 'samples_ms' => $times[$name],
            ];
            printf("%s %-8s %7d B %8.3f ms %.5f\n", $scene, $name, strlen($bytes), $samples[10], $results[$scene][$name]['ssim']);
        }
    }
}

$data = ['php' => PHP_VERSION, 'gd' => gd_info()['GD Version'], 'system' => PHP_OS.' '.php_uname('m'), 'limits' => $limits, 'results' => $results];
file_put_contents('results.js', 'const benchmark = '.json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).";\n");
