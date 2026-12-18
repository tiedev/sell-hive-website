<?php
/**
 * Copies the bootstrap dist files from vendor into the public folder.
 */

$source = __DIR__ . '/../public/vendor/twitter/bootstrap/dist';
$target = __DIR__ . '/../public/bootstrap';

if (!is_dir($source)) {
    fwrite(STDERR, "bootstrap not found in {$source} - run composer install first.\n");
    exit(1);
}

$items = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($items as $item) {
    $dest = $target . '/' . $items->getSubPathname();
    if ($item->isDir()) {
        is_dir($dest) || mkdir($dest, 0775, true);
    } else {
        is_dir(dirname($dest)) || mkdir(dirname($dest), 0775, true);
        copy($item->getPathname(), $dest);
    }
}

echo "bootstrap copied to public/bootstrap\n";
