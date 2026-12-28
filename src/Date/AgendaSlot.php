<?php

declare(strict_types=1);

namespace App\Date;

use DateTimeImmutable;
use DateTimeZone;

/** When something of the agenda takes place, in the one form its dates are stored in. */
final readonly class AgendaSlot
{
    public DateTimeImmutable $start;
    public ?DateTimeImmutable $end;

    /** Dates as a client sent them, or as they came back from the database: those are left as they are. */
    public function __construct(
        DateTimeImmutable $start,
        ?DateTimeImmutable $end,
        public bool $isAllDay,
    ) {
        $this->start = $this->asStored($start);
        $this->end = $end instanceof DateTimeImmutable ? $this->asStored($end) : null;
    }

    /** The same for two slots alike, whatever the offsets they were written with. */
    public function key(): string
    {
        return implode('|', [
            $this->isAllDay ? 'day' : 'time',
            $this->start->format(DateTimeImmutable::ATOM),
            $this->end?->format(DateTimeImmutable::ATOM) ?? '',
        ]);
    }

    private function asStored(DateTimeImmutable $datetime): DateTimeImmutable
    {
        if ($this->isAllDay) {
            // A whole day is a date, not an instant, and the date is the caller's own: read off the
            // wall clock they sent, before any conversion, then pinned to midnight UTC. Converting
            // first would move 2026-08-25T00:00+02:00 to the 24th. Set rather than parsed: PHP writes a
            // year above 9999 in a way it refuses to read back.
            return new DateTimeImmutable('1970-01-01T00:00:00+00:00')
                ->setDate((int) $datetime->format('Y'), (int) $datetime->format('n'), (int) $datetime->format('j'));
        }

        // The column is Doctrine's `datetime`, which persists the object's wall clock and drops its
        // timezone. So it can only hold UTC correctly, and an offset the caller sent has to be converted
        // here or the instant moves: 20:00+02:00 would be stored as 20:00 and read back as 20:00Z, two
        // hours late.
        //
        // The reading half of that rests on the runtime's own timezone, since Doctrine hydrates the
        // column with date_default_timezone_get() and nothing in this repository pins it. The two
        // tiers disagreed on it once already, which is what #888 was about.
        return $datetime->setTimezone(new DateTimeZone('UTC'));
    }
}
