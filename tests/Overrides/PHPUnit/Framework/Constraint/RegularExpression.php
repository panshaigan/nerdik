<?php

declare(strict_types=1);

/*
 * Project override of PHPUnit's RegularExpression constraint.
 *
 * Loaded via composer autoload-dev classmap + exclude-from-classmap so
 * assertMatchesRegularExpression failures truncate long HTML haystacks.
 */

namespace PHPUnit\Framework\Constraint;

use PHPUnit\Framework\Exception as FrameworkException;
use Tests\PHPUnit\AssertionHaystackTruncation;

use function mb_detect_encoding;
use function preg_last_error_msg;
use function preg_match;
use function sprintf;
use function strlen;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 */
final class RegularExpression extends Constraint
{
    private readonly string $pattern;

    public function __construct(string $pattern)
    {
        $this->pattern = $pattern;
    }

    /**
     * Returns a string representation of the constraint.
     */
    public function toString(): string
    {
        return sprintf(
            'matches PCRE pattern "%s"',
            $this->pattern,
        );
    }

    public function failureDescription(mixed $other): string
    {
        $stringifiedHaystack = AssertionHaystackTruncation::export($other);
        $haystackEncoding = $this->detectedEncoding($other);
        $haystackLength = is_string($other) ? strlen($other) : 0;

        $haystackInformation = sprintf(
            '%s [%s](length: %s) ',
            $stringifiedHaystack,
            $haystackEncoding,
            $haystackLength,
        );

        return $haystackInformation.$this->toString();
    }

    /**
     * Evaluates the constraint for parameter $other. Returns true if the
     * constraint is met, false otherwise.
     *
     * @throws FrameworkException
     */
    protected function matches(mixed $other): bool
    {
        $matches = @preg_match($this->pattern, $other);

        if ($matches === false) {
            throw new FrameworkException(
                sprintf(
                    'Regular expression cannot be matched: %s',
                    preg_last_error_msg(),
                ),
            );
        }

        return $matches > 0;
    }

    private function detectedEncoding(mixed $other): string
    {
        if (! is_string($other)) {
            return 'Encoding detection failed';
        }

        $detectedEncoding = mb_detect_encoding($other, null, true);

        if ($detectedEncoding === false) {
            return 'Encoding detection failed';
        }

        return $detectedEncoding;
    }
}
