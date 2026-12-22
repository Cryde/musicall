<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use App\Validator\BandSpace\TechRider\TechRiderStagePlot;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An element's or a group's label. A translation is wider or narrower than its source, so the side it sits on, and
 * its neighbours', may change with it.
 */
class LabelTranslation
{
    public string $id = '';

    #[Assert\Length(max: TechRiderStagePlot::MAX_LABEL_LENGTH, maxMessage: 'common.label.too_long')]
    public ?string $label = null;

    public ?TechRiderStagePlotLabelSide $labelSide = null;
}
