<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionMentionKind;
use App\Models\DiscussionMention;
use App\Models\User;
use App\Support\Discussions\DiscussionContextRegistry;
use DOMDocument;
use DOMElement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class DiscussionMentionParser
{
    public function __construct(
        private readonly DiscussionContextRegistry $contextRegistry,
    ) {}

    /**
     * @return Collection<int, array{kind: DiscussionMentionKind, user_id: ?int, audience_key: ?string, target_key: string}>
     */
    public function parse(Model $subject, string $html): Collection
    {
        $mentions = collect();
        $document = $this->loadDocument($html);

        if ($document === null) {
            return $mentions;
        }

        foreach ($document->getElementsByTagName('span') as $span) {
            if (! $span instanceof DOMElement) {
                continue;
            }

            $class = $span->getAttribute('class');
            if (! str_contains($class, 'mention')) {
                continue;
            }

            if (preg_match('/mention-audience-([a-z0-9_]+)/', $class, $audienceMatch)) {
                $key = $audienceMatch[1];
                if ($this->isAllowedAudienceKey($subject, $key)) {
                    $mentions->push([
                        'kind' => DiscussionMentionKind::Audience,
                        'user_id' => null,
                        'audience_key' => $key,
                        'target_key' => DiscussionMention::targetKeyForAudience($key),
                    ]);
                }

                continue;
            }

            if (str_contains($class, 'mention-user')) {
                $nickname = ltrim(trim($span->textContent), '@');
                if ($nickname !== '') {
                    $user = User::query()->where('nickname', $nickname)->first();
                    if ($user !== null) {
                        $mentions->push([
                            'kind' => DiscussionMentionKind::User,
                            'user_id' => (int) $user->id,
                            'audience_key' => null,
                            'target_key' => DiscussionMention::targetKeyForUser((int) $user->id),
                        ]);
                    }
                }
            }
        }

        return $mentions->unique('target_key')->values();
    }

    /**
     * Resolve @nickname tokens left as plain text after editor export (fallback).
     *
     * @return Collection<int, array{kind: DiscussionMentionKind, user_id: ?int, audience_key: ?string, target_key: string}>
     */
    public function parsePlainTextTokens(Model $subject, string $plainText, Collection $allowedUserIds): Collection
    {
        $mentions = collect();

        if (! preg_match_all('/@([a-zA-Z0-9_]+)/u', $plainText, $matches)) {
            return $mentions;
        }

        $nicknames = array_unique($matches[1]);

        foreach ($this->contextRegistry->audienceTokens($subject) as $token) {
            if (in_array($token['key'], $nicknames, true)) {
                $mentions->push([
                    'kind' => DiscussionMentionKind::Audience,
                    'user_id' => null,
                    'audience_key' => $token['key'],
                    'target_key' => DiscussionMention::targetKeyForAudience($token['key']),
                ]);
            }
        }

        if ($allowedUserIds->isNotEmpty()) {
            $users = User::query()
                ->whereIn('id', $allowedUserIds->all())
                ->whereIn('nickname', $nicknames)
                ->get(['id', 'nickname']);

            foreach ($users as $user) {
                $mentions->push([
                    'kind' => DiscussionMentionKind::User,
                    'user_id' => (int) $user->id,
                    'audience_key' => null,
                    'target_key' => DiscussionMention::targetKeyForUser((int) $user->id),
                ]);
            }
        }

        return $mentions->unique('target_key')->values();
    }

    private function isAllowedAudienceKey(Model $subject, string $key): bool
    {
        foreach ($this->contextRegistry->audienceTokens($subject) as $token) {
            if ($token['key'] === $key) {
                return true;
            }
        }

        return false;
    }

    private function loadDocument(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }

        $document = new DOMDocument;
        $wrapped = '<?xml encoding="utf-8"?><div id="discussion-root">'.$html.'</div>';
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded === true ? $document : null;
    }
}
