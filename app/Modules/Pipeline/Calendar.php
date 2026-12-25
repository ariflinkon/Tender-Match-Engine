<?php

namespace App\Modules\Pipeline;

use App\Models\User;
use App\Modules\Tenders\Models\Tender;
use App\Support\Brand;
use Carbon\CarbonInterface;

/** Tender dates as an iCalendar file (RFC 5545), which Google, Apple and Outlook calendars read. */
final class Calendar
{
    /** The private address of a person's calendar. It holds no session, so the key is long and can be changed. */
    public static function key(User $user): string
    {
        return substr(hash_hmac('sha256', "calendar|{$user->id}|{$user->calendar_version}", (string) config('app.key')), 0, 40);
    }

    /**
     * @param  iterable<array{Tender, ?CarbonInterface}>  $items  a tender and the person's own deadline for its deposit
     */
    public static function file(iterable $items, string $name): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.self::text(Brand::name('en')).'//Tenders//BN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.self::text($name), 'X-WR-TIMEZONE:Asia/Dhaka', 'REFRESH-INTERVAL;VALUE=DURATION:PT6H', 'X-PUBLISHED-TTL:PT6H'];
        foreach ($items as [$tender, $deposit]) {
            foreach (['closes' => $tender->closes_at, 'deposit' => $deposit, 'meeting' => $tender->meeting_at] as $kind => $time) {
                if ($time === null) {
                    continue;
                }
                array_push($lines, 'BEGIN:VEVENT', "UID:tender-{$tender->id}-$kind@geckox.net", 'DTSTAMP:'.$tender->updated_at->utc()->format('Ymd\THis\Z'), 'SEQUENCE:'.(int) $tender->amendment_no,
                    'DTSTART:'.$time->utc()->format('Ymd\THis\Z'), 'DTEND:'.$time->utc()->addMinutes(30)->format('Ymd\THis\Z'),
                    'SUMMARY:'.self::text(__("guide.calendar.$kind").': '.mb_substr($tender->title, 0, 180)),
                    'DESCRIPTION:'.self::text(implode("\n", array_filter(["ID {$tender->external_id}", $tender->office, route('tenders.show', $tender->id), $tender->officialUrl()]))));
                foreach ($kind === 'meeting' ? ['PT3H'] : ['P3D', 'P1D'] as $before) {
                    array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::text(__("guide.calendar.$kind")), "TRIGGER:-$before", 'END:VALARM');
                }
                $lines[] = 'END:VEVENT';
            }
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function text(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $text);
    }

    /** Lines hold at most 75 bytes, and a letter is never cut in two. */
    private static function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73);
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$parts, $line]);
    }
}
