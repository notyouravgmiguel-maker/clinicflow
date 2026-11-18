<?php
$sizes = [192, 512];
foreach ($sizes as $size) {
    $img = imagecreatetruecolor($size, $size);
    $bg = imagecolorallocate($img, 0, 108, 73); // primary color
    $text_color = imagecolorallocate($img, 255, 255, 255);
    imagefilledrectangle($img, 0, 0, $size, $size, $bg);
    $font_size = $size / 4;
    imagestring($img, 5, $size/2 - 20, $size/2 - 10, "PRM", $text_color); // basic fallback
    imagepng($img, __DIR__ . "/icon-{$size}.png");
    imagedestroy($img);
}
echo "Icons generated.";
