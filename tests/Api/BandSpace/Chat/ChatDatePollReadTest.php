<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Date\AgendaSlot;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\BandSpace\Filter\TaskFilter;
use App\Repository\BandSpace\TaskRepository;
use App\Tests\Factory\BandSpace\MemberAbsenceFactory;
use App\Tests\Factory\Message\MessageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What a date poll of the chat (#1646) reads as: who is away, its ranking, the open polls bar, the task it makes. */
#[ResetDatabase]
class ChatDatePollReadTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    /** @return iterable<string, array{string, string|null, bool, string, string, bool}> the slot, all day, the absence, whether it covers the slot */
    public static function absences(): iterable
    {
        $evening = ['2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00', false];

        yield 'its last day' => [...$evening, '2027-01-04', '2027-01-08', true];
        yield 'its first day' => [...$evening, '2027-01-08', '2027-01-12', true];
        yield 'the day before' => [...$evening, '2027-01-04', '2027-01-07', false];
        yield 'the day after an evening ending past midnight' => ['2027-01-08T21:00:00+01:00', '2027-01-09T02:00:00+01:00', false, '2027-01-09', '2027-01-10', false];
        yield 'the day the band reads, not the UTC one' => ['2027-07-09T00:30:00+02:00', null, false, '2027-07-09', '2027-07-09', true];
        yield 'a whole day' => ['2027-07-09', null, true, '2027-07-09', '2027-07-09', true];
        yield 'one of several days' => ['2027-01-08', '2027-01-10', true, '2027-01-10', '2027-01-11', true];
    }

    #[DataProvider('absences')]
    public function test_a_slot_says_who_declared_an_absence(string $start, ?string $end, bool $isAllDay, string $from, string $to, bool $isAbsent): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $ancien = $this->member($space, 'ancien', 3, MembershipStatus::Left);
        foreach ([$batteur, $ancien] as $member) {
            MemberAbsenceFactory::new()->create(['member' => $member, 'startDate' => new \DateTimeImmutable($from), 'endDate' => new \DateTimeImmutable($to)]);
        }
        // Hidden results hide nothing of an absence, which the agenda shows to everybody already.
        $this->datePoll($channel, $chanteuse, ['hidesResults' => true], ['Le jour dit' => self::slot($start, $end, $isAllDay), 'Un autre' => self::slot('2027-12-01', null, true)]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->getMessages($space);

        $this->assertResponseIsSuccessful();
        $options = $this->responseBody()['member'][0]['poll']['options'];
        $this->assertSame($isAbsent ? [$this->expectedMember($batteur)] : [], $options[0]['slot']['absent']);
        $this->assertSame([], $options[1]['slot']['absent']);
    }

    /** One read for all of them, and none for a page without a date poll. */
    public function test_absences_are_read_once_for_a_page_of_date_polls(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $this->datePoll($channel, $chanteuse);
        $this->datePoll($channel, $chanteuse, slots: ['a' => self::slot('2027-02-01', null, true), 'b' => self::slot('2027-02-02', null, true)]);

        $this->client->loginUser($chanteuse->user);
        $this->client->enableProfiler();
        $this->getMessages($space);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->queriesReading('band_space_member_absence'));
    }

    public function test_a_page_of_questions_reads_no_absence(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $this->poll($channel, $chanteuse);

        $this->client->loginUser($chanteuse->user);
        $this->client->enableProfiler();
        $this->getMessages($space);

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->queriesReading('band_space_member_absence'));
    }

    /** « Aucune ne me va » is last whatever its votes, and wins nothing. */
    public function test_a_date_poll_closed_without_a_date_is_ranked(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $bassiste = $this->member($space, 'bassiste', 3);
        $poll = $this->closed($this->datePoll($channel, $chanteuse, votes: [1 => [$chanteuse], 2 => [$batteur, $bassiste]]), [$chanteuse, $batteur, $bassiste]);
        $result = $this->resultOf($poll, $chanteuse);
        [$friday, $saturday, $none] = $poll->optionIds();
        self::mockTime('2027-01-08 20:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->getMessages($space);

        $this->assertResponseIsSuccessful();
        $message = array_find($this->responseBody()['member'], static fn (array $message): bool => $message['id'] === (string) $result->id);
        $this->assertEquals([
            'message_id' => (string) $poll->message->id,
            'question' => 'Enregistrement : Nuit blanche',
            'options' => [
                ['id' => $saturday, 'label' => 'samedi 9 janvier, 14:00 → 18:00', 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)], 'is_winner' => true]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T13:00:00+00:00', 'end_datetime' => '2027-01-09T17:00:00+00:00']),
                ['id' => $friday, 'label' => 'vendredi 8 janvier, 19:00 → 23:00', 'vote_count' => 0, 'voters' => [], 'is_winner' => false] + self::expectedSlot(['is_past' => true]),
                ['id' => $none, 'label' => 'Aucune ne me va', 'vote_count' => 2, 'voters' => [$this->expectedMember($batteur), $this->expectedMember($bassiste)], 'is_winner' => false, 'is_none' => true, 'slot' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur), $this->expectedMember($bassiste)],
            'not_answered' => [],
        ], $message['poll_result']);
    }

    /** @return iterable<string, array{AgendaSlot, string, bool}> the last slot, now, whether the bar still lists the poll */
    public static function moments(): iterable
    {
        $afternoon = self::slot('2027-01-09T14:00:00+01:00', '2027-01-09T18:00:00+01:00');
        yield 'a slot is still ahead' => [$afternoon, '2027-01-09 12:59:00', true];
        yield 'the last one has begun' => [$afternoon, '2027-01-09 13:01:00', false];
        yield 'the last one is long gone' => [$afternoon, '2027-03-01 10:00:00', false];
        $wholeDay = self::slot('2027-07-09', null, true);
        yield 'the last whole day is ending' => [$wholeDay, '2027-07-09 21:59:00', true];
        yield 'the last whole day is over' => [$wholeDay, '2027-07-09 22:01:00', false];
    }

    #[DataProvider('moments')]
    public function test_a_date_poll_leaves_the_bar_once_its_last_slot_has_passed(AgendaSlot $lastSlot, string $now, bool $isListed): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $this->poll($channel, $chanteuse);
        $poll = $this->datePoll($channel, $chanteuse, slots: [self::FRIDAY => self::slot('2027-01-08T19:00:00+01:00'), 'Le dernier' => $lastSlot]);
        self::mockTime($now);

        $this->client->loginUser($chanteuse->user);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/open_polls', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            [...($isListed ? ['Enregistrement : Nuit blanche'] : []), 'On enregistre quoi en premier ?'],
            array_column($this->responseBody()['member'], 'question'),
        );
        $this->assertNull($poll->closedDatetime);
    }

    /** A date is no title: the task is named after the event. */
    public function test_a_date_poll_closed_without_a_date_becomes_a_task(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->closed($this->datePoll($channel, $chanteuse, votes: [0 => [$chanteuse]]), [$chanteuse, $batteur]);
        $result = $this->resultOf($poll, $chanteuse);

        $this->client->loginUser($batteur->user);
        $this->client->request('POST', $this->url($space, $result, '/task'), [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $tasks = self::getContainer()->get(TaskRepository::class)->findByBandSpace($space, new TaskFilter());
        $this->assertCount(1, $tasks);
        $this->assertSame('Enregistrement : Nuit blanche', $tasks[0]->title);
        $this->assertStringContainsString('Résultat : vendredi 8 janvier, 19:00 → 23:00, 1 voix sur 2', (string) $tasks[0]->description);
    }

    private function getMessages(BandSpace $space): void
    {
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);
    }

    /** @param list<BandSpaceMembership> $asked */
    private function closed(ChatPoll $poll, array $asked): ChatPoll
    {
        $poll->close($poll->message->author, array_map(static fn (BandSpaceMembership $member): string => (string) $member->id, $asked), new \DateTimeImmutable('2026-12-28 08:00:00'));

        return $poll;
    }

    private function resultOf(ChatPoll $poll, BandSpaceMembership $closedBy): Message
    {
        return MessageFactory::new([
            'thread' => $poll->message->thread,
            'author' => $closedBy->user,
            'content' => 'Résultat : vendredi 8 janvier, 19:00 → 23:00, 1 voix sur 2',
            'replyTo' => $poll->message,
            'isPollResult' => true,
            'creationDatetime' => new \DateTimeImmutable('2026-12-28 08:00:00'),
        ])->create();
    }
}
