<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [];
foreach (['vedismm.xml', 'plugins/system/vedismm', 'tests'] as $path) {
    $absolute = $root . '/' . $path;
    if (is_file($absolute) && str_ends_with($absolute, '.php')) {
        $files[] = $absolute;
        continue;
    }
    if (!is_dir($absolute)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
sort($files, SORT_STRING);
foreach ($files as $file) {
    exec(PHP_BINARY . ' -l ' . escapeshellarg($file), $output, $exit);
    if ($exit !== 0) {
        echo "Lint failed: {$file}\n";
        exit(1);
    }
}
echo 'Static analysis checked ' . count($files) . " PHP files.\n";
