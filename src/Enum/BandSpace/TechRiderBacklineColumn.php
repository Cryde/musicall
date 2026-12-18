<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The columns of a backline list, in order, as both the editor and the PDF name them (#1467). The
 * editor mirrors this list in assets/js/constants/techRiderBacklineColumns.js, pinned by
 * TechRiderBacklineColumnsTest, as the patch list's columns are.
 */
enum TechRiderBacklineColumn: string implements TranslatableInterface
{
    case Quantity = 'quantity';
    case Name = 'name';
    case ProvidedBy = 'provided_by';
    case Note = 'note';

    /** In the rider's language on the PDF, which renders in it (#1498). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Quantity => 'band_space.tech_rider.backline_column.quantity',
            self::Name => 'band_space.tech_rider.backline_column.name',
            self::ProvidedBy => 'band_space.tech_rider.backline_column.provided_by',
            self::Note => 'band_space.tech_rider.backline_column.note',
        }, [], null, $locale);
    }
}
