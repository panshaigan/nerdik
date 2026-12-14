<?php

declare(strict_types=1);

namespace App\Services\Tags;

final readonly class TagCategoryStats
{
    /**
     * @param  array<string, list<array{id: int, label: string, count: int}>>  $byCategory
     */
    public function __construct(
        public array $byCategory,
    ) {}

    public static function empty(): self
    {
        $byCategory = [];
        foreach (TagCategoryStatsService::CATEGORY_KEYS as $key) {
            $byCategory[$key] = [];
        }

        return new self($byCategory);
    }

    public function isEmpty(): bool
    {
        foreach ($this->byCategory as $rows) {
            if ($rows !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function categoryKeys(): array
    {
        return TagCategoryStatsService::CATEGORY_KEYS;
    }

    /**
     * @return list<array{id: int, label: string, count: int}>
     */
    public function forCategory(string $key): array
    {
        return $this->byCategory[$key] ?? [];
    }
}
