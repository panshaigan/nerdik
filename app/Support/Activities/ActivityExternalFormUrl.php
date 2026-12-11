<?php

declare(strict_types=1);

namespace App\Support\Activities;

use Illuminate\Support\Carbon;

/**
 * Host-configured Microsoft / Google form URLs and roster acknowledgement carry.
 */
final class ActivityExternalFormUrl
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function mergeWaitlistCreatePayload(array $payload, ?Carbon $acknowledgedAt): array
    {
        if ($acknowledgedAt !== null) {
            $payload['external_form_acknowledged_at'] = $acknowledgedAt;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function mergeParticipantCreatePayload(array $payload, ?Carbon $acknowledgedAt): array
    {
        if ($acknowledgedAt !== null) {
            $payload['external_form_acknowledged_at'] = $acknowledgedAt;
        }

        return $payload;
    }

    public static function normalizeStored(?string $url): ?string
    {
        $trimmed = is_string($url) ? trim($url) : '';

        return $trimmed === '' ? null : $trimmed;
    }

    public static function isAllowedHostUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = (string) ($parsed['path'] ?? '');

        if (in_array($host, ['forms.office.com', 'forms.cloud.microsoft'], true)) {
            return str_contains(strtolower($path), 'responsepage');
        }

        if ($host === 'docs.google.com') {
            return str_contains($path, '/forms/');
        }

        return false;
    }

    public static function embedUrl(string $url): string
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return $url;
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        $query = [];
        if (isset($parsed['query']) && is_string($parsed['query']) && $parsed['query'] !== '') {
            parse_str($parsed['query'], $query);
        }

        if (in_array($host, ['forms.office.com', 'forms.cloud.microsoft'], true)) {
            if (! array_key_exists('embed', $query)) {
                $query['embed'] = 'true';
            }
        }

        if ($host === 'docs.google.com') {
            if (! array_key_exists('embedded', $query)) {
                $query['embedded'] = 'true';
            }
        }

        $rebuilt = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '');
        if (isset($parsed['port'])) {
            $rebuilt .= ':'.$parsed['port'];
        }
        $rebuilt .= $parsed['path'] ?? '';
        if ($query !== []) {
            $rebuilt .= '?'.http_build_query($query);
        }
        if (isset($parsed['fragment']) && $parsed['fragment'] !== '') {
            $rebuilt .= '#'.$parsed['fragment'];
        }

        return $rebuilt;
    }
}
