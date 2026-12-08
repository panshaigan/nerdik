<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\DiscussionBlockedTerm;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class DiscussionCensor
{
    public const CACHE_KEY = 'discussion_blocked_terms';

    /**
     * Whole words that must never be masked, even if present in the table.
     *
     * @var list<string>
     */
    private const ALLOWED_WORDS = [
        'wtf',
    ];

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function maskHtml(string $html): string
    {
        if ($html === '' || $this->terms() === []) {
            return $html;
        }

        if (! str_contains($html, '<')) {
            return $this->maskPlainText($html);
        }

        $masked = preg_replace_callback(
            '/>([^<]*)</u',
            fn (array $matches): string => '>'.$this->maskPlainText($matches[1]).'<',
            $html,
        );

        return is_string($masked) ? $masked : $html;
    }

    public function maskPlainText(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        $pattern = $this->pattern();
        if ($pattern === null) {
            return $text;
        }

        $masked = preg_replace_callback(
            $pattern,
            function (array $matches): string {
                $token = $matches[0];
                if (in_array(Str::lower($token), self::ALLOWED_WORDS, true)) {
                    return $token;
                }

                return $this->maskToken($token);
            },
            $text,
        );

        return is_string($masked) ? $masked : $text;
    }

    /**
     * @return list<string>
     */
    public function terms(): array
    {
        /** @var list<string> $terms */
        $terms = Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $words = DiscussionBlockedTerm::query()
                ->pluck('word')
                ->filter(fn (mixed $word): bool => is_string($word) && trim($word) !== '')
                ->map(fn (string $word): string => Str::lower(trim($word)))
                ->unique()
                ->values()
                ->all();

            usort($words, fn (string $a, string $b): int => Str::length($b) <=> Str::length($a));

            return $words;
        });

        return $terms;
    }

    private function pattern(): ?string
    {
        $terms = array_values(array_filter(
            $this->terms(),
            fn (string $term): bool => ! in_array($term, self::ALLOWED_WORDS, true),
        ));

        if ($terms === []) {
            return null;
        }

        $alternation = implode('|', array_map(
            fn (string $term): string => preg_quote($term, '/'),
            $terms,
        ));

        return '/(?<![\p{L}\p{N}])(?:'.$alternation.')(?![\p{L}\p{N}])/iu';
    }

    private function maskToken(string $token): string
    {
        $length = Str::length($token);
        if ($length <= 2) {
            return str_repeat('*', $length);
        }

        return Str::substr($token, 0, 1)
            .str_repeat('*', $length - 2)
            .Str::substr($token, -1);
    }
}
