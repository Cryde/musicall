<?php declare(strict_types=1);

namespace App\Validator\BandSpace\TechRider;

use Symfony\Component\Validator\Constraint;

/**
 * Whole-payload check on a backline save (#1467), run before anything is written so a refused save
 * changes nothing, as TechRiderPatchRows does for the patch list.
 */
#[\Attribute]
class TechRiderBacklineRows extends Constraint
{
    public const string ERROR_CODE = 'music_all_6c7a9bdd-5d40-4ddf-be85-ad98beb7522b';

    /** As many as a patch list direction: well past a band's backline, and what bounds one request. */
    public const int MAX_ROWS = TechRiderPatchRows::MAX_ROWS_PER_DIRECTION;

    public const int MIN_QUANTITY = 1;
    public const int MAX_QUANTITY = 99;

    public const int MAX_NAME_LENGTH = 120;
    public const int MAX_NOTE_LENGTH = 180;
    public const int MAX_ELEMENT_ID_LENGTH = TechRiderStagePlot::MAX_ELEMENT_ID_LENGTH;
    public const int MAX_SUGGESTION_LENGTH = 40;

    public string $tooManyRowsMessage = 'band_space.tech_rider.backline.too_many_rows';
    public string $invalidRowMessage = 'band_space.tech_rider.backline.row_invalid';
    public string $nameRequiredMessage = 'band_space.tech_rider.backline.name_required';
    public string $quantityOutOfRangeMessage = 'band_space.tech_rider.backline.quantity_out_of_range';
    public string $unknownProviderMessage = 'band_space.tech_rider.backline.provider_unknown';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
