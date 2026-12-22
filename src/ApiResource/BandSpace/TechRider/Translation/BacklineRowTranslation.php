<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider\Translation;

use App\Validator\BandSpace\TechRider\TechRiderBacklineRows;
use App\Validator\BandSpace\TechRider\TechRiderRowTextFields;
use Symfony\Component\Validator\Constraints as Assert;

class BacklineRowTranslation
{
    public string $id = '';

    #[Assert\NotBlank(normalizer: 'trim', message: 'band_space.tech_rider.backline.name_required')]
    #[Assert\Length(max: TechRiderBacklineRows::MAX_NAME_LENGTH, maxMessage: TechRiderRowTextFields::TOO_LONG_MESSAGE)]
    public string $name = '';
}
