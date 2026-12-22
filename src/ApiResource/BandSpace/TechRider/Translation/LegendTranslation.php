<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use App\Validator\BandSpace\TechRider\TechRiderStagePlot;
use Symfony\Component\Validator\Constraints as Assert;

class LegendTranslation
{
    /** A legend entry has no id: its place in the list. */
    public int $index = -1;

    #[Assert\Length(max: TechRiderStagePlot::MAX_LABEL_LENGTH, maxMessage: 'common.label.too_long')]
    public string $label = '';
}
