<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

trait CreatesExifPhoto
{
    private function exifPhoto(): UploadedFile
    {
        // Little-endian TIFF. IFD0 ends at 62, followed by the date and the EXIF subdirectory.
        $tiff = 'II'.pack('vVv', 42, 8, 4)
            .pack('vvV', 0x010F, 2, 4)."ABC\0"
            .pack('vvV', 0x0110, 2, 4)."X10\0"
            .pack('vvVV', 0x0132, 2, 20, 62)
            .pack('vvVV', 0x8769, 4, 1, 82)
            .pack('V', 0)."2026:02:01 10:11:12\0"
            .pack('v', 3)
            .pack('vvVV', 0x829A, 5, 1, 124)
            .pack('vvVV', 0x829D, 5, 1, 132)
            .pack('vvVV', 0x8827, 3, 1, 400)
            .pack('V*', 0, 1, 250, 28, 10);
        $exif = "Exif\0\0".$tiff;
        $jpeg = UploadedFile::fake()->image('photo.jpg', 64, 48)->get();

        return UploadedFile::fake()->createWithContent('photo.jpg',
            "\xff\xd8\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
    }
}
