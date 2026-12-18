<?php
declare(strict_types=1);

require __DIR__ . '/../api/branding.php';

function expectBrand(bool $actual, bool $expected, string $message): void
{
    if ($actual !== $expected) throw new RuntimeException($message);
}

$dir = sys_get_temp_dir() . '/seylori-brand-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Could not create temporary directory.');
$png = 'seylori-20261218-120000-12345678.png';
$jpg = 'seylori-20261218-120000-12345678.jpg';
$fake = 'seylori-20261218-120001-12345678.png';
try {
    if (!copy(__DIR__ . '/../assets/favicon-32x32.png', "$dir/$png")
        || !copy(__DIR__ . '/../assets/images/sigiriya.jpg', "$dir/$jpg")
        || file_put_contents("$dir/$fake", '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>') === false) {
        throw new RuntimeException('Could not create test fixtures.');
    }

    expectBrand(validBrandImage('', true, $dir), true, 'Empty value restores default.');
    expectBrand(validBrandImage("uploads/$png", true, $dir), true, 'Square PNG favicon is valid.');
    expectBrand(validBrandImage("uploads/$jpg", false, $dir), true, 'Uploaded JPEG logo is valid.');
    expectBrand(validBrandImage("uploads/$jpg", true, $dir), false, 'JPEG favicon must be rejected.');
    expectBrand(validBrandImage("uploads/$fake", false, $dir), false, 'SVG disguised as PNG must be rejected.');
    expectBrand(validBrandImage('uploads/seylori-20261218-120000-12345678.svg', false, $dir), false, 'SVG must be rejected.');
    expectBrand(validBrandImage('https://example.test/logo.png', false, $dir), false, 'External paths must be rejected.');
    expectBrand(validBrandImage('uploads/../favicon.ico', false, $dir), false, 'Traversal must be rejected.');
    expectBrand(validBrandImage('uploads/seylori-20261218-120000-aaaaaaaa.png', true, $dir), false, 'Missing image must be rejected.');

    $nonSquare = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAIAAAB7QOjdAAAAD0lEQVR4nGP4z8DA8J8BAAf/Af8Bf4mnAAAAAElFTkSuQmCC', true);
    if ($nonSquare === false || file_put_contents("$dir/$png", $nonSquare) === false) throw new RuntimeException('Could not create non-square PNG.');
    expectBrand(validBrandImage("uploads/$png", true, $dir), false, 'Non-square favicon must be rejected.');
    expectBrand(validBrandImage("uploads/$png", false, $dir), true, 'Non-square logo is valid.');
    echo "Branding unit tests passed.\n";
} finally {
    foreach ([$png, $jpg, $fake] as $name) {
        if (is_file("$dir/$name")) unlink("$dir/$name");
    }
    rmdir($dir);
}
