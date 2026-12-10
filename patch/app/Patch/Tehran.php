<?php
declare(strict_types=1);

namespace App\Patch;

/** Keep storage and wire values canonical. Convert only at the display boundary. */
final class Tehran
{
    public const ZONE = 'Asia/Tehran';
    public const MONTHS = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور',
        'مهر','آبان','آذر','دی','بهمن','اسفند'];

    public static function apply(): void
    {
        $_ENV['timeZone'] = self::ZONE;
        date_default_timezone_set(self::ZONE);
    }

    public static function database(\PDO $pdo): void
    {
        static $last = null;
        if ($last !== $pdo && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            // Session only. Numeric offsets work without MySQL's named zone tables.
            $offset = (new \DateTimeImmutable('now', new \DateTimeZone(self::ZONE)))->format('P');
            $pdo->exec("SET SESSION time_zone = '$offset'");
            $last = $pdo;
        }
    }

    public static function digits(string $text): string
    {
        return strtr($text, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴',
            '5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
    }

    /** Solar Hijri year, month, day and local hour/minute of an absolute instant. */
    public static function parts(int $stamp): array
    {
        $at = (new \DateTime('@' . (int) $stamp))->setTimezone(new \DateTimeZone(self::ZONE));
        $gy = (int) $at->format('Y');
        $gm = (int) $at->format('n');
        $gd = (int) $at->format('j');

        $days = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $total = 355666 + 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $days[$gm - 1];

        $jy = -1595 + 33 * intdiv($total, 12053);
        $total %= 12053;
        $jy += 4 * intdiv($total, 1461);
        $total %= 1461;
        if ($total > 365) {
            $jy += intdiv($total - 1, 365);
            $total = ($total - 1) % 365;
        }
        $jm = $total < 186 ? 1 + intdiv($total, 31) : 7 + intdiv($total - 186, 30);
        $jd = 1 + ($total < 186 ? $total % 31 : ($total - 186) % 30);

        return [$jy, $jm, $jd, (int) $at->format('G'), (int) $at->format('i')];
    }

    /** Accept only epochs and native Tehran wall dates, never arbitrary relative strings. */
    public static function display($value, string $style = 'datetime'): string
    {
        $raw = trim((string) $value);
        if (preg_match('/^\d{1,11}$/D', $raw)) {
            $stamp = (int) $raw;
            if ($stamp <= 0) return '—';
        } else {
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2})(:\d{2})?)?$/D', $raw, $match)
                || (int) $raw < 1900) return '—';
            $civil = $match[1] . ' ' . ($match[2] ?? '00:00') . ($match[3] ?? ':00');
            $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $civil, new \DateTimeZone(self::ZONE));
            if (!$at || $at->format('Y-m-d H:i:s') !== $civil) return '—';
            $stamp = $at->getTimestamp();
        }
        [$year, $month, $day, $hour, $minute] = self::parts($stamp);
        $date = $day . ' ' . self::MONTHS[$month - 1] . ' ' . $year;
        $time = sprintf('%02d:%02d', $hour, $minute);
        switch ($style) {
            case 'year': return self::digits((string) $year);
            case 'month': return self::digits(self::MONTHS[$month - 1] . ' ' . $year);
            case 'date': return self::digits($date);
            case 'time': return self::digits($time);
            case 'precise': return self::digits($date . ' ساعت ' . $time . ':' . gmdate('s', $stamp));
            case 'short': return self::digits(sprintf('%04d/%02d/%02d', $year, $month, $day));
            default: return self::digits($date . ' ساعت ' . $time);
        }
    }

    /** Older transfer records may contain a free-form bank reference. */
    public static function paymentTime(string $raw): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/D', $raw)) return $raw;
        $formatted = self::display($raw, strlen($raw) === 19 ? 'precise' : 'datetime');
        return $formatted === '—' ? $raw : $formatted;
    }

    /** Return twelve actual Persian calendar months and their Gregorian lower bound. */
    public static function yearUsage(array $history, int $now): array
    {
        [$year, $month, $day] = self::parts($now);
        $last = $year * 12 + $month - 1;
        $buckets = array_fill_keys(range($last - 11, $last), ['u' => 0, 'd' => 0]);
        $date = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(self::ZONE))
            ->setTime(12, 0)->modify('-' . ($day - 1) . ' days');
        for ($i = 0; $i < 11; ++$i) {
            $date = $date->modify('-1 day');
            $date = $date->modify('-' . (self::parts($date->getTimestamp())[2] - 1) . ' days');
        }
        $from = $date->format('Y-m-d');
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone($date->getTimezone())->format('Y-m-d');
        foreach ($history as $key => $bytes) {
            if ($key < $from || $key > $today) continue;
            [$y, $m] = self::parts((new \DateTimeImmutable($key . ' 12:00', $date->getTimezone()))->getTimestamp());
            $index = $y * 12 + $m - 1;
            if (!isset($buckets[$index])) continue;
            $buckets[$index]['u'] += $bytes['u'];
            $buckets[$index]['d'] += $bytes['d'];
        }
        $months = [];
        foreach ($buckets as $index => $bytes) {
            $months[self::digits(self::MONTHS[$index % 12] . ' ' . intdiv($index, 12))] = $bytes;
        }
        return [$from, $months];
    }
}
