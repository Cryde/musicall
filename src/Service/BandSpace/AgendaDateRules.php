<?php declare(strict_types=1);

namespace App\Service\BandSpace;

use App\Date\AgendaSlot;
use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/** Which calendar an agenda date is read on, and the date an occurrence is known by. */
readonly class AgendaDateRules
{
    /**
     * The civil timezone a band reads its agenda in. France and Belgium share it, which covers the
     * whole audience, and a per band space timezone would replace this single constant.
     */
    private const string CIVIL_TIMEZONE = 'Europe/Paris';

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /** The UTC date of the occurrence's start, the key cancellations and availability answers share. */
    public function occurrenceDateOf(DateTimeImmutable $occurrenceStart): string
    {
        return $occurrenceStart->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    }

    /** Same UTC key as the occurrence date, so "today" and "that date" are compared on one calendar. */
    public function isPast(string $occurrenceDate): bool
    {
        return $occurrenceDate < $this->occurrenceDateOf($this->clock->now());
    }

    /** Too late to propose or to keep: a slot that has begun or, for a whole day, one whose day is over. */
    public function hasPassed(AgendaSlot $slot): bool
    {
        $now = $this->clock->now();

        return $slot->start < ($slot->isAllDay ? new DateTimeImmutable($this->dayOf($now, false), $this->timezoneFor(true)) : $now);
    }

    /** The calendar day the band reads a date on. */
    public function dayOf(DateTimeImmutable $datetime, bool $isAllDay): string
    {
        return $datetime->setTimezone($this->timezoneFor($isAllDay))->format('Y-m-d');
    }

    /** Whether this date of a recurring entry has been removed. A one-off is never cancelled, only deleted. */
    public function isCancelledOn(AgendaEntry $entry, string $occurrenceDate): bool
    {
        return $entry->recurrenceFrequency !== null && $entry->exceptions->exists(
            static fn (int $key, AgendaEntryException $exception): bool => $exception->occurrenceDate->format('Y-m-d') === $occurrenceDate,
        );
    }

    /**
     * The timezone an entry's dates are stepped and read in.
     *
     * A timed entry stores a real instant, so it is stepped in the civil timezone the band reads
     * its agenda in. An all-day entry stores no instant at all: it is a calendar date pinned at UTC
     * midnight by the create and update processors. Reading that marker in Paris and writing it
     * back would land it on 23:00 the day before every winter, which is the off-by-one #819 fixed
     * on the front end, so an all-day series keeps being stepped in UTC.
     */
    public function timezoneFor(bool $isAllDay): DateTimeZone
    {
        return new DateTimeZone($isAllDay ? 'UTC' : self::CIVIL_TIMEZONE);
    }
}
