<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/landing.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Use disposable test environment');
$file = realpath(__DIR__ . '/../uploads') . DIRECTORY_SEPARATOR . 'seo-test-image.jpg';
$image=imagecreatetruecolor(1600,900);
imagefill($image,0,0,imagecolorallocate($image,34,83,144));
imagejpeg($image,$file,90);
$output=[];$status=0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/optimize-images.php') . ' ' . escapeshellarg($file),$output,$status);
if ($status !== 0) throw new RuntimeException(implode("\n",$output));
$variants=json_decode(file_get_contents($file . '.variants.json'),true);
if (empty($variants['webp'])) throw new RuntimeException('Missing WebP variants');
foreach ($variants as $format=>$images) foreach ($images as $variant) {
    $dimensions=getimagesize(dirname(__DIR__) . $variant['src']);
    if ($dimensions[0] !== $variant['width']) throw new RuntimeException('Incorrect variant dimensions');
}
$html=Landing::image('/uploads/seo-test-image.jpg','Test image','w-full',true);
if (!str_contains($html,'<picture>') || !str_contains($html,'srcset=') || !str_contains($html,'width="1600" height="900"') || !str_contains($html,'loading="eager"')) throw new RuntimeException('Image markup regression');
echo 'PASS ' . implode('/',array_keys($variants)) . " variants, dimensions, srcset and eager priority image\n";
