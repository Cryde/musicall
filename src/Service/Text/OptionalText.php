<?php declare(strict_types=1);

namespace App\Service\Text;

/** A text field nobody has to fill in, as it is stored. */
readonly class OptionalText
{
    /** Blank is nothing said, the same thing as null: storing both would make "is it filled in" two checks. */
    public function trimToNull(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
