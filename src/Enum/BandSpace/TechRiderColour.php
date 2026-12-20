<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The only colours a tech rider may use: for patch list rows, and for stage plot elements as their
 * « Couleur sur le plan », a code that marks them out on the plan and the PDF. An object's own colour
 * in 3D is its finish, TechRiderStagePlotFinish (#1537).
 *
 * A closed palette rather than a colour picker, for two reasons. Whatever renders the export
 * receives a value from a known list instead of arbitrary user CSS, and one definition keeps
 * the colours identical wherever they appear.
 *
 * Colour is load bearing here, not decoration: a patch list is read by grouping rows by
 * destination, and that grouping has to survive into the exported document.
 *
 * The stored value is the case name, not the hex. Renaming a colour or correcting a shade is
 * then a change in one place instead of an UPDATE across every rider ever written.
 *
 * Kept in step with assets/js/constants/techRiderColours.js by
 * tests/Unit/Enum/BandSpace/TechRiderColourPaletteTest.php, which fails if either side drifts.
 */
enum TechRiderColour: string implements TranslatableInterface
{
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Cyan = 'cyan';
    case Purple = 'purple';
    case Grey = 'grey';

    /** @return list<string> for Assert\Choice, which cannot take an enum directly here. */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** Matched without case, like the editor's own filter: a pasted `#DC2626` is the palette's red. */
    public static function fromHex(string $hex): ?self
    {
        foreach (self::cases() as $case) {
            if (strcasecmp($case->hex(), trim($hex)) === 0) {
                return $case;
            }
        }

        return null;
    }

    public function hex(): string
    {
        return match ($this) {
            self::Red => '#dc2626',
            self::Orange => '#ea580c',
            self::Yellow => '#ca8a04',
            self::Green => '#16a34a',
            self::Cyan => '#0891b2',
            self::Purple => '#7c3aed',
            self::Grey => '#6b7280',
        };
    }

    /** In the rider's language on the PDF, which renders in it (#1498). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Red => 'band_space.tech_rider.colour.red',
            self::Orange => 'band_space.tech_rider.colour.orange',
            self::Yellow => 'band_space.tech_rider.colour.yellow',
            self::Green => 'band_space.tech_rider.colour.green',
            self::Cyan => 'band_space.tech_rider.colour.cyan',
            self::Purple => 'band_space.tech_rider.colour.purple',
            self::Grey => 'band_space.tech_rider.colour.grey',
        }, [], null, $locale);
    }
}
