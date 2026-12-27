<?php declare(strict_types=1);

namespace App\Service\Report;

/** The words of a reported content, as the report keeps them. */
readonly class ReportTargetText
{
    /** Long enough for any real message, short enough that a pasted novel does not bloat the table. */
    private const int MAX_LENGTH = 5000;

    /** Plain text, markup removed, whitespace collapsed and capped. */
    public function of(string ...$parts): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(implode("\n", array_filter($parts, static fn (string $part): bool => $part !== '')))));

        return mb_substr($text, 0, self::MAX_LENGTH);
    }
}
