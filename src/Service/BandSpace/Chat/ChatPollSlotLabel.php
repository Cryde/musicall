<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Date\AgendaSlot;
use App\Service\BandSpace\AgendaDateRules;
use DateTimeImmutable;
use IntlDateFormatter;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A slot of a date poll in words (#1646), as the band's agenda reads it: what push, the inbox and the app
 * builds that know no date poll show. In the language of the request, and stored as it is.
 */
readonly class ChatPollSlotLabel
{
    private const string DAY_PATTERN = 'EEEE d MMMM';
    private const string TIME_PATTERN = 'HH:mm';

    public function __construct(
        private AgendaDateRules $dateRules,
        private LocaleSwitcher $localeSwitcher,
        private TranslatorInterface $translator,
    ) {
    }

    public function of(AgendaSlot $slot): string
    {
        $isRange = $slot->end instanceof DateTimeImmutable;
        $message = match (true) {
            $slot->isAllDay && $isRange => 'band_space.chat.poll_slot_days',
            $slot->isAllDay => 'band_space.chat.poll_slot_all_day',
            $isRange => 'band_space.chat.poll_slot_hours',
            default => 'band_space.chat.poll_slot_from',
        };

        return $this->translator->trans($message, [
            'day' => $this->format($slot->start, $slot, self::DAY_PATTERN),
            'start' => $this->format($slot->start, $slot, self::TIME_PATTERN),
            'end' => $this->format($slot->end, $slot, $slot->isAllDay ? self::DAY_PATTERN : self::TIME_PATTERN),
        ]);
    }

    /**
     * Never a comma between two of them, which a slot already has.
     *
     * @param list<AgendaSlot> $slots
     */
    public function listOf(array $slots): string
    {
        return implode($this->translator->trans('band_space.chat.poll_slots_separator'), array_map($this->of(...), $slots));
    }

    private function format(?DateTimeImmutable $datetime, AgendaSlot $slot, string $pattern): string
    {
        if (!$datetime instanceof DateTimeImmutable) {
            return '';
        }
        $formatter = new IntlDateFormatter(
            $this->localeSwitcher->getLocale(),
            timezone: $this->dateRules->timezoneFor($slot->isAllDay),
            pattern: $pattern,
        );

        return (string) $formatter->format($datetime);
    }
}
