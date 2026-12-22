<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the app wrote in a rider, in the language of its duplicate (#1521), keyed by the source's own ids. Worked
 * out by the client, whose editor holds the rules that name a plot's rows. Only what changes is listed.
 */
class RiderTranslations
{
    /** @var StagePlotTranslation[] */
    #[Assert\Valid]
    public array $stagePlots = [];

    /** @var PatchRowTranslation[] */
    #[Assert\Valid]
    public array $patchRows = [];

    /** @var BacklineRowTranslation[] */
    #[Assert\Valid]
    public array $backlineRows = [];
}
