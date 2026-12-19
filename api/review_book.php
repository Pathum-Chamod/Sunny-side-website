<?php
declare(strict_types=1);

require_once __DIR__ . '/branding.php';

function validateReviewBook(mixed $pages, string $uploadDir): array
{
    if (!is_array($pages) || !array_is_list($pages) || count($pages) > 100) {
        throw new InvalidArgumentException('The review book must contain at most 100 pages.');
    }
    $clean = [];
    foreach ($pages as $page) {
        if (!is_array($page) || !isset($page['image'], $page['date'])
            || !is_string($page['image']) || !is_string($page['date'])) {
            throw new InvalidArgumentException('Each review page needs an uploaded image and a date field.');
        }
        $image = trim($page['image']);
        $date = trim($page['date']);
        if ($image === '' || !validBrandImage($image, false, $uploadDir)) {
            throw new InvalidArgumentException('Upload a valid JPG, PNG or WebP for every review page.');
        }
        if (mb_strlen($date) > 60 || preg_match('/[\x00-\x1F\x7F]/', $date)) {
            throw new InvalidArgumentException('A review date is too long or contains invalid characters.');
        }
        $clean[] = ['image' => $image, 'date' => $date];
    }
    return $clean;
}

function getReviewBook(array $settings): array
{
    if (!isset($settings['review_book'])) return [];
    $pages = json_decode($settings['review_book'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($pages) || !array_is_list($pages)) {
        throw new RuntimeException('Invalid review book settings.');
    }
    foreach ($pages as $page) {
        if (!is_array($page) || !is_string($page['image'] ?? null) || !is_string($page['date'] ?? null)
            || !preg_match('/\Auploads\/seylori-[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.(jpg|png|webp)\z/', $page['image'])) {
            throw new RuntimeException('Invalid review book page.');
        }
    }
    return $pages;
}
