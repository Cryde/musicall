<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Which half of the patch list a row belongs to: what the band sends to the desk, and what it
 * needs back.
 *
 * One item holds both, because they are two tables on one page and a sound engineer reads them
 * together. Splitting them into two items would let a rider be composed with the inputs on
 * page 2 and the outputs on page 6.
 */
enum TechRiderPatchDirection: string implements TranslatableInterface
{
    case Input = 'input';
    case Output = 'output';

    /** In the rider's language on the PDF, which renders in it (#1498). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Input => 'band_space.tech_rider.patch_direction.input',
            self::Output => 'band_space.tech_rider.patch_direction.output',
        }, [], null, $locale);
    }
}
