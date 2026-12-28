<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use App\Date\AgendaSlot;
use App\Validator\BandSpace\Chat\UpcomingSlot;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/** A slot proposed in a date poll (#1646), under the rules of AgendaEntryCreate, whose dates it becomes. */
#[UpcomingSlot]
class ChatPollSlotCreate
{
    /** The last year a DATETIME column holds, where PHP reads far beyond it. */
    private const string MAX_DATE = '9999-12-31';

    #[Assert\NotBlank(message: 'band_space.agenda.datetime_required')]
    #[Assert\LessThan(self::MAX_DATE, message: 'band_space.chat.poll_slot_too_far')]
    #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
    public ?\DateTimeImmutable $startDatetime = null;

    #[Assert\LessThan(self::MAX_DATE, message: 'band_space.chat.poll_slot_too_far')]
    #[Assert\GreaterThan(propertyPath: 'startDatetime', message: 'band_space.agenda.end_before_start')]
    #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
    public ?\DateTimeImmutable $endDatetime = null;

    public bool $isAllDay = false;

    /** Null until it has a start, which the validator requires. */
    public function toSlot(): ?AgendaSlot
    {
        return $this->startDatetime instanceof \DateTimeImmutable
            ? new AgendaSlot($this->startDatetime, $this->endDatetime, $this->isAllDay)
            : null;
    }

    public static function comparableSlot(self $slot): ?string
    {
        return $slot->toSlot()?->key();
    }
}
