<?php

namespace App\Services;

/**
 * Start an artisan command as a separate background PHP process, so the request that noticed the
 * work is not slowed down (there is no queue worker / scheduler on the office PC).
 */
class BackgroundArtisan
{
    /** $command: the artisan command line, e.g. "hotspot:tick --from=router" (no user input!). */
    public static function start(string $command): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }
        if (!preg_match('/^[a-z0-9:\-]+( --?[a-z0-9\-]+(=[a-z0-9\-]+)?)*$/i', $command)) {
            throw new \InvalidArgumentException('Unsafe background command.');
        }

        $php = self::phpBinary();
        $artisan = base_path('artisan');
        try {
            if (DIRECTORY_SEPARATOR === '\\') {
                pclose(popen('start "" /B "' . $php . '" "' . $artisan . '" ' . $command . ' > NUL 2>&1', 'r'));
            } else {
                exec(escapeshellarg($php) . ' ' . escapeshellarg($artisan) . ' ' . $command . ' > /dev/null 2>&1 &');
            }
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /** php.exe next to the running PHP (php-cgi.exe under the web server). */
    public static function phpBinary(): string
    {
        if (PHP_BINARY && preg_match('/php(-cgi)?(\.exe)?$/i', PHP_BINARY)) {
            return preg_replace('/-cgi(\.exe)?$/i', '$1', PHP_BINARY);
        }
        $ini = php_ini_loaded_file();
        if ($ini) {
            foreach (['php.exe', 'php'] as $bin) {
                if (is_file(dirname($ini) . DIRECTORY_SEPARATOR . $bin)) {
                    return dirname($ini) . DIRECTORY_SEPARATOR . $bin;
                }
            }
        }

        return 'php';
    }
}
