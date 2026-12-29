<?php

declare(strict_types=1);

namespace App\Validator\BandSpace\Chat;

use Symfony\Component\Validator\Constraint;

/** A slot can only be proposed while it is still ahead (#1646). */
#[\Attribute(\Attribute::TARGET_CLASS)]
class UpcomingSlot extends Constraint
{
    public const string PASSED_CODE = 'music_all_6f0c1d5e-3a7b-4b0e-9d52-8e1f4a7c2b96';

    public string $message = 'band_space.chat.poll_slot_past';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
