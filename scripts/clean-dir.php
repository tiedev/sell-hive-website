<?php
/**
 * Deletes the given directories including their content (missing ones are ignored).
 *
 * usage: php scripts/clean-dir.php <dir> [<dir> ...]
 */

function removeDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

foreach (array_slice($argv, 1) as $dir) {
    removeDir($dir);
    echo "removed {$dir}\n";
}
