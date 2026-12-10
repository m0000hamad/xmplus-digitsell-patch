<?php
declare(strict_types=1);

namespace App\Patch;

require_once __DIR__ . '/Tehran.php';

/** Called only by the CLI installer and the existing job:run scheduler. */
final class TehranHost
{
    public static function current(): bool
    {
        $zone = '/usr/share/zoneinfo/' . Tehran::ZONE;
        $path = @realpath($zone);
        return $path !== false && @realpath('/etc/localtime') === $path;
    }

    /** A restricted FPM pool may not be able to read /etc/localtime. */
    public static function report(string $saved, int $now): string
    {
        if (self::current()) return 'verified';
        if (!preg_match('/^(\d+):(verified|unconfirmed)$/D', $saved, $m)
            || (int) $m[1] > $now || $now - (int) $m[1] > 180) return 'unknown';
        return $m[2];
    }

    public static function sync(): bool
    {
        if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Linux') return false;
        if (self::current()) return true;
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0
            || !function_exists('exec') || !is_executable('/usr/bin/timedatectl')
            || !is_dir('/run/systemd/system')) return false;

        // No shell input from the panel, settings, or restored data. Do not change the instant.
        exec('/usr/bin/timedatectl set-timezone Asia/Tehran 2>&1', $output, $code);
        clearstatcache(true);
        return $code === 0 && self::current();
    }
}
