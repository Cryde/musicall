<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use App\Validator\BandSpace\TechRider\TechRiderPatchRows;
use App\Validator\BandSpace\TechRider\TechRiderRowTextFields;
use Symfony\Component\Validator\Constraints as Assert;

/** A field left out is copied as it is. */
class PatchRowTranslation
{
    public string $id = '';

    #[Assert\Length(max: TechRiderPatchRows::MAX_NAME_LENGTH, maxMessage: TechRiderRowTextFields::TOO_LONG_MESSAGE)]
    public ?string $name = null;

    #[Assert\Length(max: TechRiderPatchRows::MAX_MICROPHONE_LENGTH, maxMessage: TechRiderRowTextFields::TOO_LONG_MESSAGE)]
    public ?string $microphone = null;

    #[Assert\Length(max: TechRiderPatchRows::MAX_STAND_LENGTH, maxMessage: TechRiderRowTextFields::TOO_LONG_MESSAGE)]
    public ?string $stand = null;

    #[Assert\Length(max: TechRiderPatchRows::MAX_MONITOR_TYPE_LENGTH, maxMessage: TechRiderRowTextFields::TOO_LONG_MESSAGE)]
    public ?string $monitorType = null;
}
