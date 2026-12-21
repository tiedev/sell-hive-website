<?php
/**
 * Composer post-autoload-dump: the classes of the application (classmap public/controller/, public/service/, ...)
 * are loaded relative to the vendor directory (public/vendor) instead of the project root.
 *
 * Composer writes their paths as <vendor>/../../public/service/..., which only works while the directory of the
 * REST API is named public. On the web server it is the directory backend/ of the website (see README.md,
 * Architecture), so the paths become <vendor>/../service/..., independent of the name of the directory.
 *
 * usage (composer.json): "post-autoload-dump": "@php scripts/relative-autoload.php"
 */

$composerDir = __DIR__ . '/../public/vendor/composer';

// file => [search, replace, what must not be left: a path relative to the project root, which is not on the server]
$replacements = [
    // autoloader of PHP >= 5.6 (normal and optimized): paths relative to __DIR__ (= public/vendor/composer)
    'autoload_static.php' => ["__DIR__ . '/../../..' . '/public/", "__DIR__ . '/../..' . '/", "'/../../..'"],
    // fallback: $baseDir is the project root, $vendorDir is public/vendor
    'autoload_classmap.php' => ['$baseDir . \'/public/', '$vendorDir . \'/../', '$baseDir . \''],
];

foreach ($replacements as $file => [$search, $replace, $rootRelative]) {
    $path = $composerDir . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "relative-autoload: $path not found\n");
        exit(1);
    }
    $code = str_replace($search, $replace, file_get_contents($path), $count);
    if (str_contains($code, $rootRelative)) {
        fwrite(STDERR, "relative-autoload: $file still contains paths relative to the project root\n");
        exit(1);
    }
    file_put_contents($path, $code);
    echo "relative-autoload: $count class paths in $file are relative to the vendor directory\n";
}
