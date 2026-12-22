<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use Symfony\Component\Validator\Constraints as Assert;

class StagePlotTranslation
{
    public string $itemId = '';

    /** @var LabelTranslation[] */
    #[Assert\Valid]
    public array $elements = [];

    /** @var LabelTranslation[] */
    #[Assert\Valid]
    public array $groups = [];

    /** @var LegendTranslation[] */
    #[Assert\Valid]
    public array $legend = [];
}
