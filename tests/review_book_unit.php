<?php
declare(strict_types=1);

require __DIR__ . '/../api/review_book.php';

function expectInvalidReviewBook(mixed $pages, string $dir): void
{
    try {
        validateReviewBook($pages, $dir);
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Invalid review book was accepted.');
}

$dir = sys_get_temp_dir() . '/seylori-review-test-' . bin2hex(random_bytes(6));
if (!mkdir($dir, 0700)) throw new RuntimeException('Could not create test directory.');
$filename = 'seylori-20261218-123456-1234abcd.png';
$file = $dir . '/' . $filename;
try {
    if (!copy(__DIR__ . '/../assets/favicon-32x32.png', $file)) throw new RuntimeException('Could not create test image.');
    $image = 'uploads/' . $filename;
    $pages = [['image' => $image, 'date' => '8/1/19'], ['image' => $image, 'date' => '']];
    if (validateReviewBook($pages, $dir) !== $pages) throw new RuntimeException('Valid pages changed.');
    if (getReviewBook(['review_book' => json_encode($pages, JSON_THROW_ON_ERROR)]) !== $pages) throw new RuntimeException('Pages did not round trip.');
    if (getReviewBook([]) !== []) throw new RuntimeException('An unset book should be empty.');
    expectInvalidReviewBook([['image' => 'https://example.test/a.png', 'date' => '']], $dir);
    expectInvalidReviewBook([['image' => '', 'date' => '']], $dir);
    expectInvalidReviewBook([['image' => $image, 'date' => str_repeat('x', 61)]], $dir);
    expectInvalidReviewBook(array_fill(0, 101, $pages[0]), $dir);
    expectInvalidReviewBook([1 => $pages[0]], $dir);
    echo "Review book unit tests passed.\n";
} finally {
    if (is_file($file)) unlink($file);
    rmdir($dir);
}
