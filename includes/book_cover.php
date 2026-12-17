<?php
/**
 * Book cover lookup. Covers are the pictures in assets/images/ that are named
 * after the book title, e.g.  "Clean Code.jpg"  for the book "Clean Code".
 * No database column is needed.
 *
 * Usage:
 *   $cover = book_cover_url($book['title']);   // URL string, or null when there is no picture
 *
 * Rules: the file name must equal the title (jpg, jpeg, png or webp). Characters that
 * Windows does not allow in file names (\ / : * ? " < > |) are left out of the title first,
 * so "Refactoring: Improving" is looked up as "Refactoring Improving.jpg".
 * Note: renaming a book in the edit form means renaming its picture too.
 */
require_once __DIR__ . '/../config/config.php';

function book_cover_url(string $title): ?string
{
    $name = trim(preg_replace('~[\\\\/:*?"<>|]~', '', $title));
    if ($name === '' || $name === '.' || $name === '..') {
        return null;
    }

    $dir = __DIR__ . '/../assets/images/';
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if (is_file($dir . $name . '.' . $ext)) {
            return BASE_URL . '/assets/images/' . rawurlencode($name . '.' . $ext);
        }
    }
    return null;
}

/**
 * Ready-to-print cover HTML: the picture if it exists, otherwise a small book-emoji box.
 * The size is written into the tag itself, so it never depends on the CSS.
 *   <?= book_cover_html($row['title']) ?>              // 48 x 68 (tables)
 *   <?= book_cover_html($row['title'], 100, 142) ?>    // bigger (cards)
 */
function book_cover_html(string $title, int $width = 48, int $height = 68): string
{
    $size = 'width:' . $width . 'px;height:' . $height . 'px;';
    $url  = book_cover_url($title);

    if ($url === null) {
        return '<span class="book-cover book-cover-empty" style="' . $size . '" title="No cover image">&#128214;</span>';
    }
    return '<img class="book-cover" width="' . $width . '" height="' . $height . '" style="' . $size
         . 'object-fit:cover;" loading="lazy" src="' . e($url) . '" alt="Cover of ' . e($title) . '">';
}
