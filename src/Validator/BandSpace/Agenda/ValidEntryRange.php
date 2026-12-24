<?php

declare(strict_types=1);

namespace App\Validator\BandSpace\Agenda;

use Symfony\Component\Validator\Constraint;

/**
 * Class-level constraint on the start and the end of an agenda entry: years a DATETIME column holds, then
 * their order.
 *
 * The order is not a `GreaterThan(propertyPath:)` because that one writes both dates in its violation, and
 * throws on a year of five digits.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class ValidEntryRange extends Constraint
{
    public const string YEAR_OUT_OF_RANGE_CODE = 'music_all_3546ec8a-26ac-47e7-9b09-a12e7ed0d4eb';

    public string $yearOutOfRangeMessage = 'band_space.agenda.year_out_of_range';
    public string $endBeforeStartMessage = 'band_space.agenda.end_before_start';

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}
