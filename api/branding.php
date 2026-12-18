<?php
declare(strict_types=1);

function validBrandImage(string $value, bool $favicon, string $uploadDir): bool
{
    if ($value === '') return true;
    if (!preg_match('/\Auploads\/(seylori-[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.(jpg|png|webp))\z/', $value, $matches)) return false;
    $mimeByExtension = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    if ($favicon && $matches[2] !== 'png') return false;
    $file = $uploadDir . '/' . $matches[1];
    if (!is_file($file)) return false;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    if ($finfo->file($file) !== $mimeByExtension[$matches[2]]) return false;
    $dimensions = getimagesize($file);
    return $dimensions !== false && (!$favicon || $dimensions[0] === $dimensions[1]);
}
