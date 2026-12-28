<?php

declare(strict_types=1);

namespace App\Tests\Unit\Date;

use App\Date\AgendaSlot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AgendaSlotTest extends TestCase
{
    /** @return iterable<string, array{string, string|null, bool, string, string|null}> start and end sent, all day, start and end stored */
    public static function slots(): iterable
    {
        yield 'an instant is stored in UTC' => ['2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00', false, '2027-01-08T18:00:00+00:00', '2027-01-08T22:00:00+00:00'];
        yield 'a summer instant too' => ['2027-07-08T00:30:00+02:00', null, false, '2027-07-07T22:30:00+00:00', null];
        yield 'a whole day is the date as written' => ['2027-01-08T00:00:00+01:00', '2027-01-10T00:00:00+01:00', true, '2027-01-08T00:00:00+00:00', '2027-01-10T00:00:00+00:00'];
        yield 'a bare date is that day' => ['2027-07-08', null, true, '2027-07-08T00:00:00+00:00', null];
    }

    #[DataProvider('slots')]
    public function test_a_slot_is_in_the_form_it_is_stored(string $start, ?string $end, bool $isAllDay, string $storedStart, ?string $storedEnd): void
    {
        $slot = $this->slot($start, $end, $isAllDay);

        $this->assertSame($storedStart, $slot->start->format(\DateTimeInterface::ATOM));
        $this->assertSame($storedEnd, $slot->end?->format(\DateTimeInterface::ATOM));
        $this->assertSame($isAllDay, $slot->isAllDay);
        // Read back from the database, it does not move again.
        $this->assertEquals($slot, new AgendaSlot($slot->start, $slot->end, $slot->isAllDay));
    }

    public function test_two_slots_are_alike_whatever_the_offset_they_were_written_with(): void
    {
        $evening = $this->slot('2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00', false);

        $this->assertSame($evening->key(), $this->slot('2027-01-08T18:00:00Z', '2027-01-08T22:00:00Z', false)->key());
        $this->assertNotSame($evening->key(), $this->slot('2027-01-08T19:00:00+01:00', null, false)->key());
        $this->assertNotSame($evening->key(), $this->slot('2027-01-08T19:00:00+01:00', '2027-01-08T22:00:00+01:00', false)->key());
        $this->assertNotSame(
            $this->slot('2027-01-08T00:00:00Z', null, true)->key(),
            $this->slot('2027-01-08T00:00:00Z', null, false)->key(),
        );
    }

    private function slot(string $start, ?string $end, bool $isAllDay): AgendaSlot
    {
        return new AgendaSlot(new \DateTimeImmutable($start), $end === null ? null : new \DateTimeImmutable($end), $isAllDay);
    }
}
