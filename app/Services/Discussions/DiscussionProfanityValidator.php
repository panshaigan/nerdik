<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DiscussionProfanityValidator
{
    public function assertCleanPlainText(string $plainText): void
    {
        $terms = config('discussions.blocked_terms', []);
        if (! is_array($terms) || $terms === []) {
            return;
        }

        $haystack = Str::lower($plainText);

        foreach ($terms as $term) {
            if (! is_string($term) || trim($term) === '') {
                continue;
            }

            if (str_contains($haystack, Str::lower(trim($term)))) {
                throw ValidationException::withMessages([
                    'body' => [__('ui.discussions.profanity_rejected')],
                ]);
            }
        }
    }
}
