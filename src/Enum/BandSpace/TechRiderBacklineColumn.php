<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The columns of a backline list, in order, as both the editor and the PDF name them (#1467). The
 * editor mirrors this list in assets/js/constants/techRiderBacklineColumns.js, pinned by
 * TechRiderBacklineColumnsTest, as the patch list's columns are.
 */
enum TechRiderBacklineColumn: string
{
    case Quantity = 'quantity';
    case Name = 'name';
    case ProvidedBy = 'provided_by';
    case Note = 'note';

    public function label(): string
    {
        return match ($this) {
            self::Quantity => 'Qté',
            self::Name => 'Désignation',
            self::ProvidedBy => 'Fourni par',
            self::Note => 'Note',
        };
    }
}
