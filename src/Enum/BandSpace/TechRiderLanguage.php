<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The language a rider is written in (#1498). A rider is a document sent to a venue, so the language
 * belongs to the rider rather than to the member exporting it: the PDF prints its fixed words, its date
 * and the catalogue's names in it, and the plot writes what it adds in it.
 *
 * The value is the locale the PDF is rendered in.
 */
enum TechRiderLanguage: string
{
    case French = 'fr';
    case English = 'en';

    /** @return list<string> for Assert\Choice, which cannot take an enum directly here. */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** Day first in both, and the month spelt out in English, so no venue reads « 03/04 » as March. */
    public function dateFormat(): string
    {
        return match ($this) {
            self::French => 'd/m/Y',
            self::English => 'j F Y',
        };
    }

    /** What the default name of a copy ends with. COPY_SUFFIXES in techRider.js, pinned by TechRiderDuplicateNameLimitsTest. */
    public function copySuffix(): string
    {
        return match ($this) {
            self::French => ' (copie)',
            self::English => ' (copy)',
        };
    }
}
