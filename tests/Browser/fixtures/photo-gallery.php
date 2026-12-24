<?php

use App\Infrastructure\Media\Media;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Relations\Pivot;

putenv('APP_CONFIG_CACHE='.sys_get_temp_dir().'/openbook-gallery-browser-config.php');
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->setLocale('it');

$photos = collect(['first', 'second'])->map(fn ($name) => (new Media)->forceFill([
    'remote_url' => "https://photos.example/{$name}.jpg",
    'mime_type' => 'image/jpeg',
    'width' => 1200,
    'height' => 800,
    'alt_text' => "Foto <{$name}>",
]));

$photos->first()->setRelation('pivot', new Pivot([
    'exif' => json_encode(['model' => 'Test Camera']),
]));

echo view('media._lightbox')->render();
foreach ([$photos, $photos->take(1)] as $album) {
    echo '<div class="ob-post__media" data-lightbox-group>';
    echo view('posts._gallery', ['photos' => $album])->render();
    echo '</div>';
}
