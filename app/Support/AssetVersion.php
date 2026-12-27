<?php

namespace App\Support;

/**
 * One short version string for everything in public/ that the service worker may cache.
 *
 * It is worked out from the files themselves (path, size, modified time), so uploading or
 * pulling a changed CSS/JS file is enough to make every phone and PC drop its old copy.
 * Nobody has to remember to raise a number.
 */
class AssetVersion
{
    /** Folders under public/ the service worker may cache from. Never uploads/ or storage/: those hold client files. */
    public const FOLDERS = ['assets', 'css', 'js', 'web', 'vendor', 'img', 'pwa'];

    private const FILES = ['offline.html', 'manifest.json'];

    private static $current;

    public static function current(): string
    {
        return static::$current ?? (static::$current = static::forPath(public_path()));
    }

    public static function forPath(string $public): string
    {
        $seen = [];

        foreach (self::FILES as $file) {
            if (is_file("$public/$file")) {
                $seen[] = $file . '|' . filesize("$public/$file") . '|' . filemtime("$public/$file");
            }
        }

        foreach (self::FOLDERS as $folder) {
            if (!is_dir("$public/$folder")) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("$public/$folder", \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $path => $file) {
                $seen[] = str_replace('\\', '/', substr($path, strlen($public))) . '|' . $file->getSize() . '|' . $file->getMTime();
            }
        }

        sort($seen);

        return substr(md5(implode("\n", $seen)), 0, 12);
    }
}
