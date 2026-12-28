<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Repository\Message\ChatPollRepository;
use App\Repository\Message\MessageRepository;
use App\Tests\Factory\BandSpace\MemberAbsenceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Asking the band chat for a date (#1646). */
#[ResetDatabase]
class ChatDatePollPostTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    /** Read by date whatever the order they were sent in, « Aucune ne me va » after them, and always several answers. */
    public function test_post_a_date_poll(): void
    {
        [$space, , $chanteuse, $batteur] = $this->band();
        MemberAbsenceFactory::new()->create(['member' => $batteur, 'startDate' => new \DateTimeImmutable('2027-01-04'), 'endDate' => new \DateTimeImmutable('2027-01-08')]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->post($space, [
            'kind' => 'dates',
            'slots' => [
                ['start_datetime' => '2027-01-10', 'is_all_day' => true],
                ['start_datetime' => '2027-01-08T19:00:00+01:00', 'end_datetime' => '2027-01-08T23:00:00+01:00'],
            ],
            'allows_multiple' => false,
            'allows_member_options' => true,
            'hides_results' => false,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $poll = $this->onlyPoll();
        [$friday, $sunday, $none] = $this->orderedIds($poll);
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'dates',
            'question' => 'Enregistrement : Nuit blanche',
            'allows_multiple' => true,
            'allows_member_options' => true,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $friday, 'label' => 'vendredi 8 janvier, 19:00 → 23:00', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['absent' => [$this->expectedMember($batteur)]]),
                ['id' => $sunday, 'label' => 'dimanche 10 janvier, toute la journée', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['start_datetime' => '2027-01-10T00:00:00+00:00', 'end_datetime' => null, 'is_all_day' => true]),
                ['id' => $none, 'label' => 'Aucune ne me va', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => [], 'is_none' => true, 'slot' => null],
            ],
            'answered' => [],
            'not_answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => true,
        ]));
    }

    /** @return iterable<string, array{string, array<string, mixed>, string, string}> locale, the slot, its label, that of « none » */
    public static function labels(): iterable
    {
        yield 'winter' => ['fr', ['start_datetime' => '2027-01-08T18:00:00.000Z', 'end_datetime' => '2027-01-08T22:00:00.000Z'], 'vendredi 8 janvier, 19:00 → 23:00', 'Aucune ne me va'];
        yield 'summer' => ['fr', ['start_datetime' => '2027-07-08T17:00:00Z', 'end_datetime' => '2027-07-08T21:00:00Z'], 'jeudi 8 juillet, 19:00 → 23:00', 'Aucune ne me va'];
        yield 'past midnight' => ['fr', ['start_datetime' => '2027-07-08T22:30:00Z', 'end_datetime' => '2027-07-08T23:30:00Z'], 'vendredi 9 juillet, 00:30 → 01:30', 'Aucune ne me va'];
        yield 'no end' => ['fr', ['start_datetime' => '2027-01-08T19:00:00+01:00'], 'vendredi 8 janvier, 19:00', 'Aucune ne me va'];
        yield 'several days' => ['fr', ['start_datetime' => '2027-01-08', 'end_datetime' => '2027-01-10', 'is_all_day' => true], 'du vendredi 8 janvier au dimanche 10 janvier', 'Aucune ne me va'];
        yield 'in English' => ['en', ['start_datetime' => '2027-01-08T19:00:00+01:00', 'end_datetime' => '2027-01-08T23:00:00+01:00'], 'Friday 8 January, 19:00 - 23:00', 'None works for me'];
        yield 'a whole day in English' => ['en', ['start_datetime' => '2027-01-08', 'is_all_day' => true], 'Friday 8 January, all day', 'None works for me'];
    }

    /**
     * What push and the app builds that know no date poll read.
     *
     * @param array<string, mixed> $slot
     */
    #[DataProvider('labels')]
    public function test_every_answer_has_a_label(string $locale, array $slot, string $expected, string $expectedNone): void
    {
        [$space, , $chanteuse] = $this->band();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->post($space, ['kind' => 'dates', 'slots' => [$slot, ['start_datetime' => '2027-12-01T19:00:00+01:00']]], ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $labels = array_column($this->responseBody()['poll']['options'], 'label');
        $this->assertSame($expected, $labels[0]);
        $this->assertSame($expectedNone, $labels[2]);
    }

    /** @return iterable<string, array{mixed, string, string, string}> */
    public static function invalidSlots(): iterable
    {
        $evening = ['start_datetime' => '2027-01-08T19:00:00+01:00', 'end_datetime' => '2027-01-08T23:00:00+01:00'];
        $other = ['start_datetime' => '2027-01-09T19:00:00+01:00'];

        yield 'none' => [[], 'poll.slots', 'Propose au moins 2 créneaux', 'bef8e338-6ae5-4caf-b8e2-50e7b0579e69'];
        yield 'one' => [[$evening], 'poll.slots', 'Propose au moins 2 créneaux', 'bef8e338-6ae5-4caf-b8e2-50e7b0579e69'];
        yield 'twenty one' => [
            array_map(static fn (int $day): array => ['start_datetime' => sprintf('2027-01-%02d', $day), 'is_all_day' => true], range(1, 21)),
            'poll.slots', 'Un sondage ne peut pas proposer plus de 20 créneaux', '756b1212-697c-468d-a9ad-50dd783bb169',
        ];
        yield 'two alike, written with another offset' => [
            [$evening, $other, ['start_datetime' => '2027-01-08T18:00:00Z', 'end_datetime' => '2027-01-08T22:00:00Z']],
            'poll.slots', 'Deux créneaux sont identiques', '7911c98d-b845-4da0-94b7-a8dac36bc55a',
        ];
        yield 'no start' => [[$evening, ['is_all_day' => false]], 'poll.slots[1].start_datetime', 'Indique une date et heure', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        yield 'an end before the start' => [
            [$evening, ['start_datetime' => '2027-01-09T19:00:00+01:00', 'end_datetime' => '2027-01-09T19:00:00+01:00']],
            'poll.slots[1].end_datetime', 'La fin doit être postérieure au début', '778b7ae0-84d3-481a-9dec-35fdb64b1d78',
        ];
        yield 'in the past' => [[['start_datetime' => '2026-12-28T10:59:00+01:00'], $other], 'poll.slots[0].start_datetime', 'Ce créneau est déjà passé', 'music_all_6f0c1d5e-3a7b-4b0e-9d52-8e1f4a7c2b96'];
        yield 'a whole day in the past' => [[['start_datetime' => '2026-12-27', 'is_all_day' => true], $other], 'poll.slots[0].start_datetime', 'Ce créneau est déjà passé', 'music_all_6f0c1d5e-3a7b-4b0e-9d52-8e1f4a7c2b96'];
        yield 'a year no column holds' => [[['start_datetime' => '+99999-01-08T19:00:00Z'], $other], 'poll.slots[0].start_datetime', 'Cette date est trop lointaine', '079d7420-2d13-460c-8756-de810eeb37d2'];
        yield 'an end no column holds' => [[$evening, ['start_datetime' => '2027-01-09T19:00:00Z', 'end_datetime' => '+99999-01-08T19:00:00Z']], 'poll.slots[1].end_datetime', 'Cette date est trop lointaine', '079d7420-2d13-460c-8756-de810eeb37d2'];
        // PHP writes such a year as « 12345-01-08 », which it then refuses to read.
        yield 'a whole day no column holds' => [[['start_datetime' => '+12345-01-08T00:00:00Z', 'is_all_day' => true], $other], 'poll.slots[0].start_datetime', 'Cette date est trop lointaine', '079d7420-2d13-460c-8756-de810eeb37d2'];
        yield 'a last day no column holds' => [[$evening, ['start_datetime' => '2027-01-09', 'end_datetime' => '+12345-01-08T00:00:00Z', 'is_all_day' => true]], 'poll.slots[1].end_datetime', 'Cette date est trop lointaine', '079d7420-2d13-460c-8756-de810eeb37d2'];
        yield 'not a list' => [['a' => $evening, 'b' => $other], 'poll.slots', 'Les créneaux du sondage sont invalides', 'ba785a8c-82cb-4283-967c-3cf342181b40'];
    }

    #[DataProvider('invalidSlots')]
    public function test_slots_are_checked(mixed $slots, string $propertyPath, string $message, string $code): void
    {
        [$space, , $chanteuse] = $this->band();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->post($space, ['kind' => 'dates', 'slots' => $slots]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation($propertyPath, $message, $code));
        $this->assertNothingWasSent();
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformedSlots(): iterable
    {
        yield 'a text for a list' => ['demain'];
        yield 'texts for slots' => [['demain', 'après-demain']];
        yield 'nulls for slots' => [[null, null]];
        yield 'a date that is none' => [[['start_datetime' => 'pas une date'], ['start_datetime' => '2027-01-08']]];
        yield 'a null byte' => [[['start_datetime' => "2027-01-08\0"], ['start_datetime' => '2027-01-09']]];
        yield 'an object for a date' => [[['start_datetime' => ['date' => '2027-01-08']], ['start_datetime' => '2027-01-09']]];
    }

    #[DataProvider('malformedSlots')]
    public function test_malformed_slots_are_refused_and_never_an_error(mixed $slots): void
    {
        [$space, , $chanteuse] = $this->band();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->post($space, ['kind' => 'dates', 'slots' => $slots]);

        $this->assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_BAD_REQUEST, Response::HTTP_UNPROCESSABLE_ENTITY], (string) $this->client->getResponse()->getContent());
        $this->assertNothingWasSent();
    }

    /** @param array<string, mixed> $poll @param array<string, string> $server */
    private function post(BandSpace $space, array $poll, array $server = []): void
    {
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/chat/messages', ['content' => 'Enregistrement : Nuit blanche', 'poll' => $poll], $server + self::HEADERS);
    }

    private function onlyPoll(): ChatPoll
    {
        $polls = self::getContainer()->get(ChatPollRepository::class)->findAll();
        $this->assertCount(1, $polls);

        return $polls[0];
    }

    private function assertNothingWasSent(): void
    {
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->count());
    }
}
