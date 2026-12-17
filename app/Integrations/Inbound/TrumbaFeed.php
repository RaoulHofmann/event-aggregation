<?php

namespace App\Integrations\Inbound;

/**
 * Trumba publishes every public calendar as an iCalendar feed at
 * https://www.trumba.com/calendars/{web name}.ics, so a Trumba connection is a
 * calendar feed whose address is built from the calendar's web name.
 */
class TrumbaFeed
{
    private const NAME = '[A-Za-z0-9][A-Za-z0-9._-]{0,99}';

    /** Accepts a web name such as "sea_campus" or any trumba.com calendar address. */
    public static function url(string $input): string
    {
        $input = trim($input);
        if (preg_match('/^'.self::NAME.'$/D', $input)) {
            return self::build($input);
        }

        $parts = parse_url(preg_replace('/^webcal:/i', 'https:', $input));
        $host = strtolower($parts['host'] ?? '');
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || ! in_array($host, ['trumba.com', 'www.trumba.com'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! preg_match('#^/calendars/('.self::NAME.'?)(?:\.(?:ics|json|rss|xml|csv))?/?$#Di', $parts['path'] ?? '', $match)) {
            throw new ImportException('Enter the Trumba calendar web name, such as sea_campus, or its trumba.com/calendars address.');
        }

        return self::build($match[1], $parts['query'] ?? null);
    }

    private static function build(string $name, ?string $query = null): string
    {
        return 'https://www.trumba.com/calendars/'.$name.'.ics'.($query ? '?'.$query : '');
    }
}
