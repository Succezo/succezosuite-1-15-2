<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!extension_loaded('gd')) throw new RuntimeException('GD is required');
$root = realpath(dirname(__DIR__));
foreach (array_slice($argv, 1) as $argument) {
    $file = realpath($argument);
    if (!$file || (!str_starts_with($file, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR) && !str_starts_with($file, $root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR))) throw new RuntimeException('Use an existing image inside uploads or assets');
    $size = @getimagesize($file);
    if (!$size || $size[0] * $size[1] > 40000000 || filesize($file) > 20 * 1024 * 1024) throw new RuntimeException('Unsupported or oversized source image');
    $source = imagecreatefromstring(file_get_contents($file));
    if (!$source) throw new RuntimeException('Cannot decode image');
    $variants = [];
    foreach (array_unique([min(640,$size[0]),min(1200,$size[0])]) as $width) {
        $height = (int)round($size[1] * $width / $size[0]);
        $image = imagecreatetruecolor($width,$height);
        imagealphablending($image,false); imagesavealpha($image,true);
        imagecopyresampled($image,$source,0,0,0,0,$width,$height,$size[0],$size[1]);
        foreach (['webp','avif'] as $format) {
            $encode = 'image' . $format;
            if (!function_exists($encode)) continue;
            $output = $file . '.w' . $width . '.' . $format;
            if (!$encode($image,$output,80)) throw new RuntimeException('Cannot write image variant');
            $variants[$format][] = ['src'=>'/' . str_replace(DIRECTORY_SEPARATOR,'/',substr($output,strlen($root)+1)), 'width'=>$width];
        }
    }
    file_put_contents($file . '.variants.json',json_encode($variants,JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),LOCK_EX);
    echo 'Optimized ' . basename($file) . " (original preserved)\n";
}
