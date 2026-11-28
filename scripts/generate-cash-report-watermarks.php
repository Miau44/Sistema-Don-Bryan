<?php

declare(strict_types=1);

$directory = dirname(__DIR__).'/public/images/pdf-watermarks';
$sources = [
    'simbolo_verde_sin_fondo.png' => ['simbolo_verde_marca_de_agua.png', 0.18],
    'olla_de_monedas_sin_fondo.png' => ['olla_de_monedas_marca_de_agua.png', 0.13],
];

foreach ($sources as $sourceName => [$targetName, $opacity]) {
    $sourcePath = $directory.'/'.$sourceName;
    $targetPath = $directory.'/'.$targetName;
    $source = imagecreatefrompng($sourcePath);
    if ($source === false) {
        throw new RuntimeException("No se pudo leer {$sourcePath}");
    }

    $watermark = imagecreatetruecolor(imagesx($source), imagesy($source));
    imagealphablending($watermark, false);
    imagesavealpha($watermark, true);

    for ($y = 0; $y < imagesy($source); $y++) {
        for ($x = 0; $x < imagesx($source); $x++) {
            $rgba = imagecolorat($source, $x, $y);
            $sourceAlpha = ($rgba >> 24) & 0x7F;
            $alpha = (int) round(127 - ((127 - $sourceAlpha) * $opacity));
            $color = imagecolorallocatealpha(
                $watermark,
                ($rgba >> 16) & 0xFF,
                ($rgba >> 8) & 0xFF,
                $rgba & 0xFF,
                $alpha,
            );
            imagesetpixel($watermark, $x, $y, $color);
        }
    }

    if (! imagepng($watermark, $targetPath, 9)) {
        throw new RuntimeException("No se pudo guardar {$targetPath}");
    }

    imagedestroy($watermark);
    imagedestroy($source);
    echo $targetName.' alpha='.number_format($opacity * 100, 0)."%\n";
}
