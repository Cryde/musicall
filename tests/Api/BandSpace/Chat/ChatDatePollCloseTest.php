<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryAvailability;
use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Enum\Notification\PushCategory;
use App\Messenger\SendPushNotification;
use App\Repository\BandSpace\AgendaEntryAvailabilityRepository;
use App\Repository\BandSpace\AgendaEntryRepository;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\Message\MessageRepository;
use App\Tests\Double\RecordingHub;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Closing a date poll of the chat (#1646): the slots kept go to the agenda, and one message says so. */
#[ResetDatabase]
class ChatDatePollCloseTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    public function test_the_slot_kept_goes_to_the_agenda_with_those_who_voted_for_it(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $bassiste = $this->member($space, 'bassiste', 3);
        $claviste = $this->member($space, 'claviste', 4);
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$chanteuse, $batteur], 1 => [$claviste], 2 => [$bassiste]]);
        [$friday, $saturday, $none] = $poll->optionIds();
        $hub = self::getContainer()->get(RecordingHub::class);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['option_ids' => [$friday], 'title' => 'Enregistrement : Nuit blanche', 'location' => 'Studio Pigalle']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'dates',
            'question' => 'Enregistrement : Nuit blanche',
            'allows_multiple' => true,
            'allows_member_options' => false,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $friday, 'label' => self::FRIDAY, 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 2, 'voters' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)]]
                    + self::expectedSlot(['is_kept' => true]),
                ['id' => $saturday, 'label' => self::SATURDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($claviste)]]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T13:00:00+00:00', 'end_datetime' => '2027-01-09T17:00:00+00:00']),
                ['id' => $none, 'label' => 'Aucune ne me va', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($bassiste)], 'is_none' => true, 'slot' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur), $this->expectedMember($bassiste), $this->expectedMember($claviste)],
            'not_answered' => [],
            'closed_datetime' => '2026-12-28T10:00:00+00:00',
            'can_close' => false,
        ]));

        $entries = $this->entries();
        $this->assertCount(1, $entries);
        $this->assertEquals(
            ['Enregistrement : Nuit blanche', 'Studio Pigalle', null, '2027-01-08 18:00', '2027-01-08 22:00', false, true, (string) $chanteuse->user->id, (string) $space->id],
            [$entries[0]->title, $entries[0]->location, $entries[0]->description, $entries[0]->eventDatetime->format('Y-m-d H:i'), $entries[0]->endDatetime?->format('Y-m-d H:i'), $entries[0]->isAllDay, $entries[0]->askAvailability, (string) $entries[0]->creator?->id, (string) $entries[0]->bandSpace->id],
        );
        // Who chose another slot has not said anything of this one.
        $this->assertSame(['bassiste' => 'no', 'batteur' => 'yes', 'chanteuse' => 'yes'], $this->availabilitiesOf($entries[0], '2027-01-08'));

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)->findAll();
        $this->assertCount(1, $activities);
        $this->assertSame(['entry_created', (string) $entries[0]->id, ['title' => 'Enregistrement : Nuit blanche']], [$activities[0]->type, $activities[0]->resourceId, $activities[0]->payload]);

        // An ordinary message, that its author can edit or delete, and not a ranking.
        $message = $this->onlyAnswerTo($poll);
        $this->assertSame('C\'est calé : vendredi 8 janvier, 19:00 → 23:00.', $message->content);
        $this->assertFalse($message->isPollResult);
        $this->assertSame((string) $chanteuse->user->id, (string) $message->author->id);
        $this->assertSame([['agenda', (string) $entries[0]->id, 'Enregistrement : Nuit blanche']], $this->cardsOf($message));

        $signals = array_map(static fn ($update): array => json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR), $hub->updates);
        $this->assertContains(['type' => 'band_space_changed', 'band_space_id' => (string) $space->id, 'module' => 'agenda'], $signals);
        $this->assertContains('band_space_message', array_column($signals, 'type'));

        // One push each, the entry's: the chat message sends none.
        $this->assertSame([PushCategory::BandAgenda], array_values(array_unique(array_map(static fn (SendPushNotification $push): mixed => $push->category, $this->queuedPushes()), SORT_REGULAR)));
        $this->assertEqualsCanonicalizing(
            [(string) $batteur->user->id, (string) $bassiste->user->id, (string) $claviste->user->id],
            array_map(static fn (SendPushNotification $push): string => $push->userId, $this->queuedPushes()),
        );
    }

    public function test_two_slots_kept_are_two_entries_and_one_message_with_two_cards(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$batteur], 1 => [$batteur, $chanteuse]]);
        [$friday, $saturday] = $poll->optionIds();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        // The later one first: the band reads them by date all the same.
        $this->close($space, $poll, ['option_ids' => [$saturday, $friday], 'title' => 'Répétition']);

        $this->assertResponseIsSuccessful();
        $entries = $this->entries();
        $this->assertSame(['2027-01-08 18:00', '2027-01-09 13:00'], array_map(static fn (AgendaEntry $entry): string => $entry->eventDatetime->format('Y-m-d H:i'), $entries));
        $this->assertSame(['batteur' => 'yes'], $this->availabilitiesOf($entries[0], '2027-01-08'));
        $this->assertSame(['batteur' => 'yes', 'chanteuse' => 'yes'], $this->availabilitiesOf($entries[1], '2027-01-09'));

        $message = $this->onlyAnswerTo($poll);
        $this->assertSame('C\'est calé : vendredi 8 janvier, 19:00 → 23:00 ; samedi 9 janvier, 14:00 → 18:00.', $message->content);
        $this->assertEqualsCanonicalizing(
            [['agenda', (string) $entries[0]->id, 'Répétition'], ['agenda', (string) $entries[1]->id, 'Répétition']],
            $this->cardsOf($message),
        );
    }

    /** @return iterable<string, array{string, string, string|null, bool, string, string, string}> locale, start and end, all day, then the text, the start stored and the day answered for */
    public static function slotsKept(): iterable
    {
        yield 'winter' => ['fr', '2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00', false, 'C\'est calé : vendredi 8 janvier, 19:00 → 23:00.', '2027-01-08 18:00', '2027-01-08'];
        yield 'summer' => ['fr', '2027-07-08T19:00:00+02:00', '2027-07-08T23:00:00+02:00', false, 'C\'est calé : jeudi 8 juillet, 19:00 → 23:00.', '2027-07-08 17:00', '2027-07-08'];
        yield 'past midnight' => ['fr', '2027-07-09T00:30:00+02:00', null, false, 'C\'est calé : vendredi 9 juillet, 00:30.', '2027-07-08 22:30', '2027-07-08'];
        yield 'a whole day' => ['fr', '2027-01-08', null, true, 'C\'est calé : vendredi 8 janvier, toute la journée.', '2027-01-08 00:00', '2027-01-08'];
        yield 'in the language of whoever closes' => ['en', '2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00', false, 'It\'s settled: Friday 8 January, 19:00 - 23:00.', '2027-01-08 18:00', '2027-01-08'];
    }

    #[DataProvider('slotsKept')]
    public function test_the_message_and_the_agenda_give_the_slot_of_the_poll(string $locale, string $start, ?string $end, bool $isAllDay, string $text, string $storedStart, string $occurrenceDate): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, [], ['Le jour dit' => self::slot($start, $end, $isAllDay), 'Un autre' => self::slot('2027-12-01', null, true)], [0 => [$chanteuse]]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['option_ids' => [$poll->optionIds()[0]], 'title' => 'Répétition'], ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($text, $this->onlyAnswerTo($poll)->content);
        $entry = $this->entries()[0];
        $this->assertSame([$storedStart, $isAllDay], [$entry->eventDatetime->format('Y-m-d H:i'), $entry->isAllDay]);
        $this->assertSame(['chanteuse' => 'yes'], $this->availabilitiesOf($entry, $occurrenceDate));
    }

    /** @return iterable<string, array{string, array<int, int>, string}> locale, votes per option, the sentence */
    public static function results(): iterable
    {
        yield 'one slot ahead' => ['fr', [0 => 2, 1 => 1], 'Résultat : vendredi 8 janvier, 19:00 → 23:00, 2 voix sur 2'];
        yield 'a tie' => ['fr', [0 => 1, 1 => 1], 'Résultat : égalité à 1 voix sur 2 (vendredi 8 janvier, 19:00 → 23:00 ; samedi 9 janvier, 14:00 → 18:00)'];
        yield 'none ahead of a slot' => ['fr', [0 => 1, 2 => 2], 'Résultat : vendredi 8 janvier, 19:00 → 23:00, 1 voix sur 2'];
        yield 'only none' => ['fr', [2 => 2], 'Résultat : aucune date ne convient'];
        yield 'nobody answered' => ['fr', [], 'Résultat : aucune réponse'];
        yield 'one slot ahead in English' => ['en', [0 => 2], 'Result: Friday 8 January, 19:00 - 23:00, 2 votes out of 2'];
        yield 'only none in English' => ['en', [2 => 1], 'Result: no date works'];
    }

    /**
     * « Clôturer sans date » ends it as a question.
     *
     * @param array<int, int> $voteCounts
     */
    #[DataProvider('results')]
    public function test_closing_without_a_date_gives_the_ranking_alone(string $locale, array $voteCounts, string $expected): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: self::votesOf([$chanteuse, $batteur], $voteCounts));
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['option_ids' => []], ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $message = $this->onlyAnswerTo($poll);
        $this->assertSame($expected, $message->content);
        $this->assertTrue($message->isPollResult);
        $this->assertSame([], $this->cardsOf($message));
        $this->assertSame([], $this->entries());
        $this->assertSame([PushCategory::BandChat], array_map(static fn (SendPushNotification $push): mixed => $push->category, $this->queuedPushes()));
    }

    /** What the app builds of #1645 send, on a poll they draw as a question. */
    public function test_an_empty_body_closes_without_a_date(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$chanteuse]]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->client->request('POST', $this->url($space, $poll->message, '/poll/close'), [], [], self::HEADERS);

        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->onlyAnswerTo($poll)->isPollResult);
        $this->assertSame([], $this->entries());
    }

    /** What a browser sends for a POST without a body: no Content-Type either. */
    public function test_an_empty_body_needs_no_content_type(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse]]);

        $this->client->loginUser($chanteuse->user);
        // Empty, or the test client puts a form's.
        $this->client->request('POST', $this->url($space, $poll->message, '/poll/close'), [], [], ['CONTENT_TYPE' => '', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Résultat : Nuit blanche, 1 voix sur 2', $this->onlyAnswerTo($poll)->content);
    }

    /** @return iterable<string, array{\Closure(ChatPoll): array<string, mixed>, string, string, string}> the body, then the violation */
    public static function refusedClosings(): iterable
    {
        $choice = '8e179f1b-97aa-4560-a02f-2a8b42e49df7';
        yield 'no title' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[0]], 'title' => '  '], 'title', 'Indique un titre', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        yield 'a title too long' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[0]], 'title' => str_repeat('é', 256)], 'title', 'Le titre ne peut pas dépasser 255 caractères', 'd94b19cc-114f-4f44-9cc4-4138e80a87b9'];
        yield 'a place too long' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[0]], 'title' => 'Répète', 'location' => str_repeat('é', 256)], 'location', 'Le lieu ne peut pas dépasser 255 caractères', 'd94b19cc-114f-4f44-9cc4-4138e80a87b9'];
        yield 'none' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[2]], 'title' => 'Répète'], 'option_ids[0]', 'Ce créneau ne fait pas partie du sondage', $choice];
        yield 'an answer of nowhere' => [static fn (): array => ['option_ids' => ['nulle-part'], 'title' => 'Répète'], 'option_ids[0]', 'Ce créneau ne fait pas partie du sondage', $choice];
        yield 'something else than an id' => [static fn (): array => ['option_ids' => [['a' => 'b']], 'title' => 'Répète'], 'option_ids[0]', 'Ce créneau ne fait pas partie du sondage', $choice];
        yield 'a null' => [static fn (): array => ['option_ids' => [null], 'title' => 'Répète'], 'option_ids[0]', 'Ce créneau ne fait pas partie du sondage', 'ad32d13f-c3d4-423b-909a-857b961eb720'];
        yield 'the same twice' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[0], $poll->optionIds()[0]], 'title' => 'Répète'], 'option_ids', 'Deux créneaux sont identiques', '7911c98d-b845-4da0-94b7-a8dac36bc55a'];
        yield 'a slot begun' => [static fn (ChatPoll $poll): array => ['option_ids' => [$poll->optionIds()[1], $poll->optionIds()[0]], 'title' => 'Répète'], 'option_ids[1]', 'Ce créneau est déjà passé', $choice];
        yield 'six' => [static fn (): array => ['option_ids' => ['1', '2', '3', '4', '5', '6'], 'title' => 'Répète'], 'option_ids', 'Tu peux garder 5 créneaux au maximum', '756b1212-697c-468d-a9ad-50dd783bb169'];
    }

    /** @param \Closure(ChatPoll): array<string, mixed> $body */
    #[DataProvider('refusedClosings')]
    public function test_only_slots_ahead_are_kept(\Closure $body, string $propertyPath, string $message, string $code): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$chanteuse]]);
        // Friday's slot has begun, Saturday's has not.
        self::mockTime('2027-01-08 18:01:00');

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, $body($poll));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation($propertyPath, $message, $code));
        $this->assertStillOpen($poll);
    }

    public function test_a_question_keeps_no_slot(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse]]);

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['option_ids' => [$poll->optionIds()[0]], 'title' => 'Répète']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation('option_ids[0]', 'Ce créneau ne fait pas partie du sondage', '8e179f1b-97aa-4560-a02f-2a8b42e49df7'));
        $this->assertStillOpen($poll);
    }

    public function test_another_member_puts_nothing_in_the_agenda(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$batteur]]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->close($space, $poll, ['option_ids' => [$poll->optionIds()[0]], 'title' => 'Répète']);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Seul l\'auteur du sondage ou un administrateur peut le clôturer'));
        $this->assertStillOpen($poll);
    }

    /** Entries, answers, closing and message are one transaction: the second entry fails, and the first goes with it. */
    public function test_an_entry_that_fails_leaves_the_poll_open_and_sends_nothing(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$chanteuse]]);
        self::mockTime('2026-12-28 10:00:00');
        self::getContainer()->get(EntityManagerInterface::class)->getEventManager()->addEventListener(Events::prePersist, new class {
            private int $entries = 0;

            public function prePersist(PrePersistEventArgs $event): void
            {
                if ($event->getObject() instanceof AgendaEntry && ++$this->entries === 2) {
                    throw new \RuntimeException('The agenda is on strike.');
                }
            }
        });

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['option_ids' => array_slice($poll->optionIds(), 0, 2), 'title' => 'Répète']);

        $this->assertResponseStatusCodeSame(Response::HTTP_INTERNAL_SERVER_ERROR);
        $this->assertStillOpen($poll);
        $this->assertSame([], $this->queuedPushes());
        $this->assertSame([], self::getContainer()->get(RecordingHub::class)->updates);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $server
     */
    private function close(BandSpace $space, ChatPoll $poll, array $body, array $server = []): void
    {
        $this->client->jsonRequest('POST', $this->url($space, $poll->message, '/poll/close'), $body, $server + self::HEADERS);
    }

    /** Read through the connection: a failed transaction leaves the entity manager closed. */
    private function assertStillOpen(ChatPoll $poll): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $this->assertNull($connection->fetchOne('SELECT closed_datetime FROM chat_poll WHERE id = ?', [$poll->id]));
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM chat_poll_option WHERE is_kept = 1'));
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . $this->tableOf(AgendaEntry::class)));
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . $this->tableOf(AgendaEntryAvailability::class)));
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM message'));
    }

    /** @param class-string $entity */
    private function tableOf(string $entity): string
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getClassMetadata($entity)->getTableName();
    }

    /** @return list<AgendaEntry> by date */
    private function entries(): array
    {
        return self::getContainer()->get(AgendaEntryRepository::class)->findBy([], ['eventDatetime' => 'ASC']);
    }

    /** @return array<string, string> username => answer for this date, by username */
    private function availabilitiesOf(AgendaEntry $entry, string $occurrenceDate): array
    {
        $answers = [];
        foreach (self::getContainer()->get(AgendaEntryAvailabilityRepository::class)->findForOccurrence($entry, new \DateTimeImmutable($occurrenceDate)) as $availability) {
            $answers[$availability->membership->user->username] = $availability->answer->value;
        }
        ksort($answers);

        return $answers;
    }

    private function onlyAnswerTo(ChatPoll $poll): Message
    {
        $answers = self::getContainer()->get(MessageRepository::class)->findBy(['replyTo' => $poll->message]);
        $this->assertCount(1, $answers);

        return $answers[0];
    }

    /** @return list<array{string, string, string}> type, target and label */
    private function cardsOf(Message $message): array
    {
        $rows = self::getContainer()->get(Connection::class)->fetchAllNumeric('SELECT target_type, target_id, label FROM message_attachment WHERE message_id = ?', [$message->id]);

        return array_map(static fn (array $row): array => array_map(strval(...), $row), $rows);
    }

    /** @return list<SendPushNotification> */
    private function queuedPushes(): array
    {
        return array_values(array_filter(
            array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), self::getQueuedMessages('async')),
            static fn (object $message): bool => $message instanceof SendPushNotification,
        ));
    }
}
