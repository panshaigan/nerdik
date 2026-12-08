<?php

use App\Enums\TimeDisplayFormat;
use App\Support\Browse\BrowseSearchUrl;
use App\Support\RichText;
use Carbon\Carbon;
use Illuminate\Support\HtmlString;

if (! function_exists('auth_recaptcha_enforced')) {
    /**
     * Whether Google reCAPTCHA must be validated on auth flows (registration, forgot-password).
     */
    function auth_recaptcha_enforced(): bool
    {
        if (! filter_var(config('services.recaptcha.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return filled((string) config('captcha.sitekey'))
            && filled((string) config('captcha.secret'));
    }
}

if (! function_exists('auth_recaptcha_api_script')) {
    /**
     * Explicit-render api.js tag. data-navigate-once prevents Livewire wire:navigate from reloading it.
     */
    function auth_recaptcha_api_script(): HtmlString
    {
        $src = 'https://www.google.com/recaptcha/api.js?'.http_build_query([
            'render' => 'explicit',
            'onload' => 'nerdikRecaptchaOnload',
        ]);

        $onloadCallback = <<<'HTML'
<script data-navigate-once>
    window.nerdikRecaptchaOnload = window.nerdikRecaptchaOnload || function () {
        window.dispatchEvent(new Event('nerdik:recaptcha-loaded'));
    };
</script>
HTML;

        return new HtmlString(
            $onloadCallback.'<script src="'.e($src).'" async defer data-navigate-once></script>'
        );
    }
}

if (! function_exists('browser_timezone_from_request')) {
    /**
     * Read and validate the browser timezone cookie set by client-side JS.
     */
    function browser_timezone_from_request(): ?string
    {
        $raw = request()->cookie('browser_timezone');
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = rawurldecode($raw);

        return in_array($decoded, timezone_identifiers_list(), true) ? $decoded : null;
    }
}

if (! function_exists('default_profile_timezone')) {
    /**
     * Default IANA timezone for new or unset user profiles.
     */
    function default_profile_timezone(): string
    {
        return 'Europe/Warsaw';
    }
}

if (! function_exists('display_timezone')) {
    /**
     * Timezone used for displaying datetimes in the UI.
     * Profile timezone wins for authenticated users; guests use the browser cookie; fallback is Europe/Warsaw.
     */
    function display_timezone(): string
    {
        if (auth()->check() && auth()->user()->timezone) {
            return auth()->user()->timezone;
        }

        return browser_timezone_from_request() ?? default_profile_timezone();
    }
}

if (! function_exists('display_time_format')) {
    /**
     * Clock display preference for the current request.
     * Authenticated users use profile setting; guests default to 24-hour.
     */
    function display_time_format(): TimeDisplayFormat
    {
        if (auth()->check()) {
            return auth()->user()->time_display_format;
        }

        return TimeDisplayFormat::TwentyFourHour;
    }
}

if (! function_exists('time_format_php_token')) {
    function time_format_php_token(): string
    {
        return display_time_format() === TimeDisplayFormat::TwelveHour ? 'h:i A' : 'H:i';
    }
}

if (! function_exists('time_format_iso_token')) {
    function time_format_iso_token(): string
    {
        return display_time_format() === TimeDisplayFormat::TwelveHour ? 'h:mm A' : 'HH:mm';
    }
}

if (! function_exists('apply_display_time_format_to_php')) {
    /**
     * Map PHP date-format time tokens to the user's clock preference.
     * Keeps {@see datetime_local_input_format()} on 24-hour tokens when the UI format uses them.
     */
    function apply_display_time_format_to_php(string $format): string
    {
        if (display_time_format() === TimeDisplayFormat::TwentyFourHour) {
            return $format;
        }

        return str_replace(
            ['H:i:s', 'G:i:s', 'H:i', 'G:i', 'H'],
            ['h:i:s A', 'g:i:s A', 'h:i A', 'g:i A', 'h A'],
            $format,
        );
    }
}

if (! function_exists('apply_display_time_format_to_iso')) {
    /**
     * Map Carbon isoFormat time tokens to the user's clock preference.
     */
    function apply_display_time_format_to_iso(string $isoFormat): string
    {
        if ($isoFormat === 'lll') {
            return display_time_format() === TimeDisplayFormat::TwelveHour
                ? 'D MMM YYYY, h:mm A'
                : 'D MMM YYYY, HH:mm';
        }

        if (display_time_format() === TimeDisplayFormat::TwentyFourHour) {
            return $isoFormat;
        }

        return str_replace(
            ['HH:mm', 'HH:00', 'HH'],
            ['h:mm A', 'h A', 'h'],
            $isoFormat,
        );
    }
}

if (! function_exists('format_time_in_user_tz')) {
    /**
     * Format only the clock portion in the display timezone.
     *
     * @param  Carbon|DateTimeInterface|string|null  $date
     */
    function format_time_in_user_tz($date): string
    {
        return format_in_user_tz($date, 'H:i');
    }
}

if (! function_exists('datetime_local_input_format')) {
    /**
     * PHP date() pattern for datetime picker text inputs (Flatpickr value in the field).
     */
    function datetime_local_input_format(): string
    {
        return (string) config('ui-datetime.input_format', 'Y-m-d H:i');
    }
}

if (! function_exists('format_datetime_local_input')) {
    /**
     * @param  Carbon|DateTimeInterface|string|null  $date
     */
    function format_datetime_local_input($date): string
    {
        return format_in_user_tz($date, datetime_local_input_format());
    }
}

if (! function_exists('parse_datetime_to_utc')) {
    /**
     * Parse a datetime string (e.g. from datetime-local input) as the current user's timezone and return Carbon in UTC.
     * Use when saving to DB so all datetimes are stored in UTC.
     */
    function parse_datetime_to_utc(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = str_replace('T', ' ', trim($value));

        return Carbon::parse($normalized, display_timezone())->setTimezone('UTC');
    }
}

if (! function_exists('format_in_user_tz')) {
    /**
     * Format a date/time in the display timezone (profile, browser cookie, or Europe/Warsaw fallback).
     * All datetimes are stored in UTC in the database.
     *
     * @param  Carbon|DateTimeInterface|string|null  $date
     */
    function format_in_user_tz($date, string $format = 'Y-m-d H:i'): string
    {
        if ($date === null) {
            return '';
        }
        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);

        $format = apply_display_time_format_to_php($format);
        $carbon = $carbon->setTimezone(display_timezone())->locale(app()->getLocale());

        // Support translated month/day names when format uses textual tokens.
        // Falls back to PHP date formatting for numeric-only formats.
        return strpbrk($format, 'DFlM') !== false
            ? $carbon->translatedFormat($format)
            : $carbon->format($format);
    }
}

if (! function_exists('format_datetime_in_user_tz')) {
    /**
     * Locale-aware datetime formatting via Carbon isoFormat tokens.
     *
     * @param  Carbon|DateTimeInterface|string|null  $date
     */
    function format_datetime_in_user_tz($date, string $isoFormat = 'lll'): string
    {
        if ($date === null) {
            return '';
        }

        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);

        $isoFormat = apply_display_time_format_to_iso($isoFormat);

        return $carbon->setTimezone(display_timezone())->locale(app()->getLocale())->isoFormat($isoFormat);
    }
}

if (! function_exists('format_date_in_user_tz')) {
    /**
     * Locale-aware date-only formatting (keeps locale-specific day/month order).
     *
     * @param  Carbon|DateTimeInterface|string|null  $date
     */
    function format_date_in_user_tz($date, ?int $dateType = null): string
    {
        if ($date === null) {
            return '';
        }

        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        $tz = display_timezone();

        $carbon = $carbon->setTimezone($tz)->locale(app()->getLocale());
        if (! class_exists(IntlDateFormatter::class)) {
            return $carbon->isoFormat('ll');
        }

        $resolvedDateType = $dateType ?? IntlDateFormatter::MEDIUM;
        $formatter = new IntlDateFormatter(
            app()->getLocale(),
            $resolvedDateType,
            IntlDateFormatter::NONE,
            $tz
        );

        $formatted = $formatter->format($carbon);

        return $formatted === false ? $carbon->isoFormat('ll') : $formatted;
    }
}

if (! function_exists('date_range_template')) {
    /**
     * Return a locale-specific date range template with fallback to English/default.
     */
    function date_range_template(string $style, string $variant): string
    {
        $locale = app()->getLocale();
        $fallbackLocale = (string) config('date_formats.fallback_locale', config('app.fallback_locale', 'en'));

        $custom = config("date_formats.ranges.{$style}.{$locale}.{$variant}");
        if (is_string($custom) && $custom !== '') {
            return $custom;
        }

        $fallback = config("date_formats.ranges.{$style}.{$fallbackLocale}.{$variant}");
        if (is_string($fallback) && $fallback !== '') {
            return $fallback;
        }

        $defaults = [
            'same_day' => ':start_weekday_short, :start_month_short :start_day, :year',
            'same_month' => ':start_weekday_short, :start_month_short :start_day - :end_weekday_short, :end_day, :year',
            'same_year' => ':start_weekday_short, :start_month_short :start_day - :end_weekday_short, :end_month_short :end_day, :year',
            'different_year' => ':start_weekday_short, :start_month_short :start_day, :start_year - :end_weekday_short, :end_month_short :end_day, :end_year',
        ];

        return $defaults[$variant] ?? ':start_month_short :start_day, :start_year - :end_month_short :end_day, :end_year';
    }
}

if (! function_exists('format_date_range_localized')) {
    /**
     * Reusable locale-aware date range formatter with configurable templates.
     *
     * @param  Carbon|DateTimeInterface|string|null  $start
     * @param  Carbon|DateTimeInterface|string|null  $end
     */
    function format_date_range_localized($start, $end, string $style = 'compact'): string
    {
        if ($start === null || $end === null) {
            return '';
        }

        $tz = display_timezone();
        $locale = app()->getLocale();

        $s = ($start instanceof Carbon ? $start->copy() : Carbon::parse($start))->setTimezone($tz)->locale($locale);
        $e = ($end instanceof Carbon ? $end->copy() : Carbon::parse($end))->setTimezone($tz)->locale($locale);

        $variant = 'different_year';
        if ($s->isSameDay($e)) {
            $variant = 'same_day';
        } elseif ($s->isSameYear($e) && $s->isSameMonth($e)) {
            $variant = 'same_month';
        } elseif ($s->isSameYear($e)) {
            $variant = 'same_year';
        }

        $template = date_range_template($style, $variant);

        $startMonthLongGenitive = ltrim((string) preg_replace('/^\d+\s+/u', '', $s->isoFormat('D MMMM')));
        $endMonthLongGenitive = ltrim((string) preg_replace('/^\d+\s+/u', '', $e->isoFormat('D MMMM')));

        return strtr($template, [
            ':start_day' => $s->translatedFormat('j'),
            ':end_day' => $e->translatedFormat('j'),
            ':year' => $s->translatedFormat('Y'),
            ':start_year' => $s->translatedFormat('Y'),
            ':end_year' => $e->translatedFormat('Y'),
            ':start_month_short' => $s->translatedFormat('M'),
            ':end_month_short' => $e->translatedFormat('M'),
            ':start_month_long' => $s->translatedFormat('F'),
            ':end_month_long' => $e->translatedFormat('F'),
            ':start_month_long_genitive' => $startMonthLongGenitive,
            ':end_month_long_genitive' => $endMonthLongGenitive,
            ':start_weekday_short' => $s->translatedFormat('D'),
            ':end_weekday_short' => $e->translatedFormat('D'),
        ]);
    }
}

if (! function_exists('format_datetime_range_compact')) {
    /**
     * Format a datetime range in user's timezone while avoiding repeated parts:
     * - same day: "Mon D, YYYY · HH:mm - HH:mm"
     * - same month/year: "Mon D HH:mm → D HH:mm, YYYY"
     * - same year: "Mon D HH:mm → Mon D HH:mm, YYYY"
     * - different years: "Mon D, YYYY HH:mm → Mon D, YYYY HH:mm"
     *
     * @param  Carbon|DateTimeInterface|string|null  $start
     * @param  Carbon|DateTimeInterface|string|null  $end
     */
    function format_datetime_range_compact($start, $end): string
    {
        if ($start === null || $end === null) {
            return '';
        }

        $tz = display_timezone();

        $locale = app()->getLocale();
        $s = ($start instanceof Carbon ? $start->copy() : Carbon::parse($start))->setTimezone($tz)->locale($locale);
        $e = ($end instanceof Carbon ? $end->copy() : Carbon::parse($end))->setTimezone($tz)->locale($locale);

        if ($s->isSameDay($e)) {
            return $s->translatedFormat('D j M Y').' · '.format_time_in_user_tz($s).' - '.format_time_in_user_tz($e);
        }

        if ($s->isSameYear($e) && $s->isSameMonth($e)) {
            return $s->translatedFormat('D j M').' '.format_time_in_user_tz($s).' → '.$e->translatedFormat('D j').' '.format_time_in_user_tz($e).', '.$s->translatedFormat('Y');
        }

        if ($s->isSameYear($e)) {
            return $s->translatedFormat('D j M').' '.format_time_in_user_tz($s).' → '.$e->translatedFormat('D j M').' '.format_time_in_user_tz($e).', '.$s->translatedFormat('Y');
        }

        return $s->translatedFormat('D j M Y').' '.format_time_in_user_tz($s).' → '.$e->translatedFormat('D j M Y').' '.format_time_in_user_tz($e);
    }
}

if (! function_exists('format_date_range_compact')) {
    /**
     * Format a date-only range in user's timezone while avoiding repeated parts:
     * - same day: "Mon D, YYYY"
     * - same month/year: "Mon D–D, YYYY"
     * - same year: "Mon D → Mon D, YYYY"
     * - different years: "Mon D, YYYY → Mon D, YYYY"
     *
     * @param  Carbon|DateTimeInterface|string|null  $start
     * @param  Carbon|DateTimeInterface|string|null  $end
     */
    function format_date_range_compact($start, $end): string
    {
        return format_date_range_localized($start, $end, 'compact');
    }
}

if (! function_exists('format_activity_duration_compact')) {
    /**
     * Human-readable duration from total minutes (e.g. "1 h 30 min", "45 min").
     */
    function format_activity_duration_compact(?int $totalMinutes): ?string
    {
        if ($totalMinutes === null || $totalMinutes < 1) {
            return null;
        }

        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;
        $parts = [];
        if ($h > 0) {
            $parts[] = __('ui.activities.duration_hours_part', ['n' => $h]);
        }
        if ($m > 0) {
            $parts[] = __('ui.activities.duration_minutes_part', ['n' => $m]);
        }

        return $parts === [] ? null : implode(' ', $parts);
    }
}

if (! function_exists('format_number')) {
    /**
     * Locale-aware number formatting using PHP's intl extension.
     * Falls back to a simple string cast if intl is not available.
     */
    function format_number(int|float|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (! class_exists(NumberFormatter::class)) {
            return (string) $value;
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, max(0, $decimals));

        $formatted = $formatter->format((float) $value);

        return $formatted === false ? (string) $value : $formatted;
    }
}

if (! function_exists('rich_text_sanitize')) {
    /**
     * Sanitize rich HTML (e.g. from TinyMCE) before saving to the database.
     */
    function rich_text_sanitize(?string $html): ?string
    {
        return RichText::sanitize($html);
    }
}

if (! function_exists('rich_text')) {
    /**
     * Purified HTML safe for {!! rich_text($model->description) !!} in Blade.
     */
    function rich_text(?string $stored, bool $prioritizeFirstImage = false): HtmlString
    {
        return RichText::html($stored, $prioritizeFirstImage);
    }
}

if (! function_exists('rich_text_excerpt')) {
    /**
     * Plain excerpt for cards and previews (no HTML).
     */
    function rich_text_excerpt(?string $stored, int $limit = 120): string
    {
        return RichText::excerpt($stored, $limit);
    }
}

if (! function_exists('return_path_from_uri')) {
    /**
     * Extract the path segment from a URI or path string.
     */
    function return_path_from_uri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : $uri;
    }
}

if (! function_exists('is_invalid_return_path')) {
    /**
     * Paths that must never be stored or used as a `return` destination.
     */
    function is_invalid_return_path(string $pathOrUri): bool
    {
        $path = return_path_from_uri($pathOrUri);

        if (preg_match('#^/livewire(?:/|-)#', $path) === 1) {
            return true;
        }

        if (preg_match('#^/(activities|events)/[^/]+/edit$#', $path) === 1) {
            return true;
        }

        if (in_array($path, ['/login', '/register', '/forgot-password'], true)) {
            return true;
        }

        if (str_starts_with($path, '/reset-password')) {
            return true;
        }

        return in_array($path, ['/activities/create', '/events/create'], true);
    }
}

if (! function_exists('safe_return_url')) {
    /**
     * Validate an app-internal return URL (path + optional query only).
     */
    function safe_return_url(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $url = trim($url);

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            $parts = parse_url($url);
            $host = $parts['host'] ?? null;
            if ($host === null || strcasecmp($host, request()->getHost()) !== 0) {
                return null;
            }
            if (isset($parts['port']) && (int) $parts['port'] !== (int) request()->getPort()) {
                return null;
            }

            $path = $parts['path'] ?? '/';
            $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';
            $url = $path.$query;
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        if (is_invalid_return_path($url)) {
            return null;
        }

        if (return_path_from_uri($url) === '/search') {
            $url = BrowseSearchUrl::normalizeReturnUrl($url);
        }

        return $url;
    }
}

if (! function_exists('remember_browsing_return_url')) {
    /**
     * Persist a validated browsing URL for Livewire sub-requests.
     */
    function remember_browsing_return_url(?string $url): void
    {
        $safe = safe_return_url($url);
        if ($safe !== null) {
            session(['browsing.return' => $safe]);
        }
    }
}

if (! function_exists('browsing_return_url')) {
    /**
     * Best-effort current browsing URL (path + query) for `return` links.
     */
    function browsing_return_url(): string
    {
        $currentUri = request()->getRequestUri();
        if (! is_invalid_return_path($currentUri)) {
            return $currentUri;
        }

        $fromReferer = safe_return_url(request()->headers->get('referer'));
        if ($fromReferer !== null) {
            return $fromReferer;
        }

        $fromSession = safe_return_url(session('browsing.return'));
        if ($fromSession !== null) {
            return $fromSession;
        }

        return route('search.index', [], false) ?: '/search';
    }
}

if (! function_exists('current_return_url')) {
    /**
     * Current request path and query, suitable for a `return` query param.
     */
    function current_return_url(): string
    {
        return browsing_return_url();
    }
}

if (! function_exists('url_with_return')) {
    /**
     * Append a validated `return` query param to a URL.
     */
    function url_with_return(string $url, ?string $return = null): string
    {
        $return = safe_return_url($return ?? current_return_url());
        if ($return === null) {
            return $url;
        }

        $parts = parse_url($url);
        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $query['return'] = $return;

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $user = $parts['user'] ?? '';
        $pass = isset($parts['pass']) ? ':'.$parts['pass'] : '';
        $auth = $user !== '' ? $user.$pass.'@' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $authority = $host !== '' ? $auth.$host.$port : '';
        $path = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $scheme.$authority.$path.'?'.http_build_query($query).$fragment;
    }
}

if (! function_exists('login_url')) {
    /**
     * Login URL that carries a validated `return` path for post-auth redirect.
     */
    function login_url(?string $return = null): string
    {
        return url_with_return(route('login'), $return);
    }
}

if (! function_exists('legal_placeholders')) {
    /**
     * @return array<string, string>
     */
    function legal_placeholders(): array
    {
        $country = (string) config('legal.operator_country', '');

        return [
            'app' => (string) config('app.name', 'nerdik'),
            'operator' => (string) (config('legal.operator_name') ?: config('app.name', 'nerdik')),
            'country' => $country !== '' ? $country : (string) __('legal.placeholders.country'),
            'email' => (string) (config('legal.contact_email') ?: config('mail.from.address', 'hello@example.com')),
            'date' => (string) config('legal.effective_date', ''),
        ];
    }
}

if (! function_exists('legal_replace')) {
    /**
     * Replace :placeholder tokens in legal copy strings or nested arrays.
     */
    function legal_replace(mixed $value): mixed
    {
        if (is_string($value)) {
            $replaced = $value;

            foreach (legal_placeholders() as $key => $replacement) {
                $replaced = str_replace(':'.$key, $replacement, $replaced);
            }

            return $replaced;
        }

        if (! is_array($value)) {
            return $value;
        }

        $result = [];

        foreach ($value as $key => $item) {
            $result[$key] = legal_replace($item);
        }

        return $result;
    }
}

if (! function_exists('profile_timezone_ids')) {
    /**
     * @return list<string>
     */
    function profile_timezone_ids(): array
    {
        return [
            'Europe/Warsaw',
            'UTC',
            'Europe/London',
            'Europe/Berlin',
            'Europe/Paris',
            'America/New_York',
            'America/Chicago',
            'America/Los_Angeles',
            'Asia/Tokyo',
            'Australia/Sydney',
        ];
    }
}

if (! function_exists('profile_timezone_options')) {
    /**
     * @return list<array{id: string, name: string}>
     */
    function profile_timezone_options(): array
    {
        return array_map(
            fn (string $timezoneId): array => [
                'id' => $timezoneId,
                'name' => $timezoneId,
            ],
            profile_timezone_ids(),
        );
    }
}
