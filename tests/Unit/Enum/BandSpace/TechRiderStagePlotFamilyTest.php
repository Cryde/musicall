<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderStagePlotFamily;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotIconCategory;
use PHPUnit\Framework\TestCase;

class TechRiderStagePlotFamilyTest extends TestCase
{
    public function test_the_catalogue_lists_the_families_in_a_musicians_order(): void
    {
        $sections = array_map(
            static fn (TechRiderStagePlotFamily $family): string => sprintf('%d %s', $family->position(), $family->label()),
            TechRiderStagePlotFamily::cases(),
        );

        self::assertSame([
            '0 Batterie',
            '1 Percussions',
            '2 Guitares et basses',
            '3 Cordes',
            '4 Claviers',
            '5 Vents',
            '6 Amplis et effets',
            '7 Machines et DJ',
            '8 Son',
            '9 Lumière',
            '10 Divers',
        ], $sections);
    }

    /** A family with no icon would be an empty section in the picker. */
    public function test_every_family_has_an_icon(): void
    {
        $used = array_unique(array_map(
            static fn (TechRiderStagePlotIcon $icon): string => $icon->family()->value,
            TechRiderStagePlotIcon::cases(),
        ));

        self::assertSame([], array_values(array_diff(array_column(TechRiderStagePlotFamily::cases(), 'value'), $used)));
    }

    /** The chips filter by category: an icon must stay under the chip its family is under. */
    public function test_an_icon_is_under_the_category_of_its_family(): void
    {
        self::assertSame(TechRiderStagePlotIconCategory::Instrument, TechRiderStagePlotIcon::SaxophoneAlto->category());
        self::assertSame(TechRiderStagePlotIconCategory::Instrument, TechRiderStagePlotIcon::GuitarAmp->category());
        self::assertSame(TechRiderStagePlotIconCategory::Audio, TechRiderStagePlotIcon::VocalMic->category());
        self::assertSame(TechRiderStagePlotIconCategory::Lighting, TechRiderStagePlotIcon::Strobe->category());
        self::assertSame(TechRiderStagePlotIconCategory::Other, TechRiderStagePlotIcon::Riser->category());
    }
}
