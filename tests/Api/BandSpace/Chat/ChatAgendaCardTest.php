<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryException;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\AgendaRecurrenceFrequency;
use App\Enum\BandSpace\AvailabilityAnswer;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Repository\Message\MessageAttachmentRepository;
use App\Repository\Message\MessageRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\AgendaEntryAvailabilityFactory;
use App\Tests\Factory\BandSpace\AgendaEntryFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\MemberAbsenceFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\Message\MessageAttachmentFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\Message\ValidChatAttachmentsValidator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * An agenda card in the chat shows its date and asks for availability (#1547).
 */
#[ResetDatabase]
class ChatAgendaCardTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_a_one_off_entry_shows_its_date_and_the_tally(): void
    {
        [$space, $viewer, $viewerMembership, $bassiste] = $this->band();
        $entry = $this->oneOff($space, $viewer, '2030-07-06 18:00:00', '2030-07-06 21:00:00', 'Studio Bleu');
        $this->answer($entry, '2030-07-06', $bassiste, AvailabilityAnswer::Yes);
        $this->answer($entry, '2030-07-06', $viewerMembership, AvailabilityAnswer::No);
        $message = $this->messageWith($space, $viewer, $entry, null);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répète', [
                'occurrence_date' => '2030-07-06',
                'starts_at' => '2030-07-06T18:00:00+00:00',
                'ends_at' => '2030-07-06T21:00:00+00:00',
                'is_all_day' => false,
                'location' => 'Studio Bleu',
                'status' => 'upcoming',
                'asks_availability' => true,
                'can_answer' => true,
                'my_answer' => 'no',
                'totals' => ['yes' => 1, 'no' => 1, 'absent' => 0, 'pending' => 1],
            ]),
        ]));
    }

    public function test_an_occurrence_of_a_series_shows_that_date_and_its_own_answers(): void
    {
        [$space, $viewer, , $bassiste] = $this->band();
        $entry = $this->weekly($space, $viewer);
        // Another week's answer, which says nothing about this one.
        $this->answer($entry, '2030-07-09', $bassiste, AvailabilityAnswer::Yes);
        $message = $this->messageWith($space, $viewer, $entry, '2030-07-16');

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répétition', [
                'occurrence_date' => '2030-07-16',
                'starts_at' => '2030-07-16T18:00:00+00:00',
                'ends_at' => '2030-07-16T20:00:00+00:00',
                'is_all_day' => false,
                'location' => null,
                'status' => 'upcoming',
                'asks_availability' => true,
                'can_answer' => true,
                'my_answer' => null,
                'totals' => ['yes' => 0, 'no' => 0, 'absent' => 0, 'pending' => 3],
            ]),
        ]));
    }

    public function test_a_past_date_shows_the_final_tally_and_takes_no_answer(): void
    {
        [$space, $viewer, , $bassiste] = $this->band();
        $entry = $this->oneOff($space, $viewer, '2025-07-06 18:00:00', null, null);
        $this->answer($entry, '2025-07-06', $bassiste, AvailabilityAnswer::Yes);
        $message = $this->messageWith($space, $viewer, $entry, null);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répète', [
                'occurrence_date' => '2025-07-06',
                'starts_at' => '2025-07-06T18:00:00+00:00',
                'ends_at' => null,
                'is_all_day' => false,
                'location' => null,
                'status' => 'past',
                'asks_availability' => true,
                'can_answer' => false,
                'my_answer' => null,
                'totals' => ['yes' => 1, 'no' => 0, 'absent' => 0, 'pending' => 2],
            ]),
        ]));
    }

    public function test_a_removed_occurrence_reads_as_cancelled_with_no_tally(): void
    {
        [$space, $viewer, , $bassiste] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $this->answer($entry, '2030-07-16', $bassiste, AvailabilityAnswer::Yes);
        $message = $this->messageWith($space, $viewer, $entry, '2030-07-16');
        $this->cancel($entry, '2030-07-16');

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répétition', [
                'occurrence_date' => '2030-07-16',
                'starts_at' => '2030-07-16T18:00:00+00:00',
                'ends_at' => '2030-07-16T20:00:00+00:00',
                'is_all_day' => false,
                'location' => null,
                'status' => 'cancelled',
                'asks_availability' => true,
                'can_answer' => false,
                'my_answer' => null,
                'totals' => null,
            ]),
        ]));
    }

    public function test_an_entry_that_does_not_ask_shows_its_date_only(): void
    {
        [$space, $viewer, $viewerMembership] = $this->band();
        $entry = AgendaEntryFactory::new([
            'bandSpace' => $space,
            'creator' => $viewer,
            'title' => 'Concert',
            'eventDatetime' => $this->utc('2030-07-06 00:00:00'),
            'isAllDay' => true,
            'askAvailability' => false,
        ])->create();
        // Kept from when it asked, and not shown.
        $this->answer($entry, '2030-07-06', $viewerMembership, AvailabilityAnswer::Yes);
        $message = $this->messageWith($space, $viewer, $entry, null);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Concert', [
                'occurrence_date' => '2030-07-06',
                'starts_at' => '2030-07-06T00:00:00+00:00',
                'ends_at' => null,
                'is_all_day' => true,
                'location' => null,
                'status' => 'upcoming',
                'asks_availability' => false,
                'can_answer' => false,
                'my_answer' => null,
                'totals' => null,
            ]),
        ]));
    }

    public function test_a_declared_absence_counts_until_answered(): void
    {
        [$space, $viewer, $viewerMembership, $bassiste] = $this->band();
        $entry = $this->oneOff($space, $viewer, '2030-07-06 18:00:00', null, null);
        MemberAbsenceFactory::new([
            'member' => $viewerMembership,
            'startDate' => new DateTimeImmutable('2030-07-05'),
            'endDate' => new DateTimeImmutable('2030-07-07'),
        ])->create();
        // Answering replaces the absence, for that member only.
        MemberAbsenceFactory::new([
            'member' => $bassiste,
            'startDate' => new DateTimeImmutable('2030-07-06'),
            'endDate' => new DateTimeImmutable('2030-07-06'),
        ])->create();
        $this->answer($entry, '2030-07-06', $bassiste, AvailabilityAnswer::Yes);
        $message = $this->messageWith($space, $viewer, $entry, null);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répète', [
                'occurrence_date' => '2030-07-06',
                'starts_at' => '2030-07-06T18:00:00+00:00',
                'ends_at' => null,
                'is_all_day' => false,
                'location' => null,
                'status' => 'upcoming',
                'asks_availability' => true,
                'can_answer' => true,
                'my_answer' => 'absent',
                'totals' => ['yes' => 1, 'no' => 0, 'absent' => 1, 'pending' => 1],
            ]),
        ]));
    }

    /** A card with nothing to say about a date stays the chip every installed app already draws. */
    public function test_no_agenda_object_without_a_date_this_reader_can_see(): void
    {
        [$space, $viewer] = $this->band();
        $series = $this->weekly($space, $viewer);
        $elsewhere = $this->oneOff(BandSpaceFactory::new()->create(), $viewer, '2030-07-06 18:00:00', null, null);
        $message = MessageFactory::new([
            'thread' => $this->channelOf($space),
            'author' => $viewer,
            'content' => 'trois cartes',
            'creationDatetime' => new \DateTimeImmutable('2026-12-20 10:00:00'),
        ])->create();
        $deletedId = 'c0ffee00-0000-4000-8000-000000000001';
        foreach ([[$deletedId, 'Showcase Fnac'], [(string) $elsewhere->id, 'Ailleurs'], [(string) $series->id, 'Répétition']] as [$targetId, $label]) {
            MessageAttachmentFactory::new([
                'message' => $message,
                'targetType' => BandSpaceSearchResultType::Agenda,
                'targetId' => $targetId,
                'label' => $label,
                // A date a deleted or hidden entry would name, which changes nothing.
                'agendaOccurrenceDate' => $targetId === (string) $series->id ? null : new DateTimeImmutable('2030-07-06'),
            ])->create();
        }
        $expected = [
            ['type' => 'agenda', 'target_id' => (string) $elsewhere->id, 'label' => 'Ailleurs', 'is_available' => false],
            ['type' => 'agenda', 'target_id' => (string) $series->id, 'label' => 'Répétition', 'is_available' => true],
            ['type' => 'agenda', 'target_id' => $deletedId, 'label' => 'Showcase Fnac', 'is_available' => false],
        ];
        usort($expected, static fn (array $a, array $b): int => strcmp($a['target_id'], $b['target_id']));

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, $expected, 'trois cartes'));
    }

    /** The series was moved off the stored date: there is no time left to show, so it is the chip again. */
    public function test_a_date_the_series_no_longer_has_falls_back_to_the_chip(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $message = $this->messageWith($space, $viewer, $entry, '2030-07-17');

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            ['type' => 'agenda', 'target_id' => (string) $entry->id, 'label' => 'Répétition', 'is_available' => true],
        ]));
    }

    public function test_a_space_pending_deletion_takes_no_answer(): void
    {
        [$space, $viewer] = $this->band(['deletionScheduledDatetime' => new DateTimeImmutable('+30 days')]);
        $entry = $this->oneOff($space, $viewer, '2030-07-06 18:00:00', null, null);
        $message = $this->messageWith($space, $viewer, $entry, null);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $viewer, $message, [
            $this->card($entry, 'Répète', [
                'occurrence_date' => '2030-07-06',
                'starts_at' => '2030-07-06T18:00:00+00:00',
                'ends_at' => null,
                'is_all_day' => false,
                'location' => null,
                'status' => 'upcoming',
                'asks_availability' => true,
                'can_answer' => false,
                'my_answer' => null,
                'totals' => ['yes' => 0, 'no' => 0, 'absent' => 0, 'pending' => 3],
            ]),
        ]));
    }

    public function test_the_message_window_carries_the_card(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $message = $this->messageWith($space, $viewer, $entry, '2030-07-16');

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/message_window?around=' . $message->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessageWindow',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/message_window',
            '@type' => 'ChatMessageWindow',
            'band_space_id' => (string) $space->id,
            'messages' => [
                $this->expectedMessage($space, $viewer, $message, [$this->upcomingSeriesCard($entry)], 'regarde'),
            ],
            'has_older' => false,
            'has_newer' => false,
            'total_items' => 1,
        ]);
    }

    public function test_a_pinned_message_carries_the_card(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $message = $this->messageWith($space, $viewer, $entry, '2030-07-16');
        $message->pinnedDatetime = new DateTimeImmutable('2026-12-20 11:00:00');
        $message->pinnedBy = $viewer;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/pinned_messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/pinned_messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    ...$this->expectedMessage($space, $viewer, $message, [$this->upcomingSeriesCard($entry)], 'regarde'),
                    'is_pinned' => true,
                    'pinned_datetime' => '2026-12-20T11:00:00+00:00',
                    'pinned_by_username' => 'batteur',
                    'pinned_by_display_name' => 'batteur',
                ],
            ],
        ]);
    }

    public function test_posting_a_date_of_a_series_stores_it(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $channel = $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-16']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $message = $this->onlyMessageOf($channel);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            ...$this->expectedMessage($space, $viewer, $message, [$this->upcomingSeriesCard($entry)], ''),
        ]);
        $this->assertSame(['2030-07-16'], $this->storedDates($message));
    }

    /** A one-off reads its date live, so a moved event never leaves a stale one behind. */
    public function test_posting_a_one_off_with_its_date_stores_no_date(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->oneOff($space, $viewer, '2030-07-06 18:00:00', null, null);
        $channel = $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-06']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $message = $this->onlyMessageOf($channel);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            ...$this->expectedMessage($space, $viewer, $message, [
                $this->card($entry, 'Répète', [
                    'occurrence_date' => '2030-07-06',
                    'starts_at' => '2030-07-06T18:00:00+00:00',
                    'ends_at' => null,
                    'is_all_day' => false,
                    'location' => null,
                    'status' => 'upcoming',
                    'asks_availability' => true,
                    'can_answer' => true,
                    'my_answer' => null,
                    'totals' => ['yes' => 0, 'no' => 0, 'absent' => 0, 'pending' => 3],
                ]),
            ], ''),
        ]);
        $this->assertSame([null], $this->storedDates($message));
    }

    /** What every installed app build sends: still accepted, and drawn as the chip it always was. */
    public function test_posting_a_series_without_a_date_still_works(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $channel = $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $message = $this->onlyMessageOf($channel);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            ...$this->expectedMessage($space, $viewer, $message, [
                ['type' => 'agenda', 'target_id' => (string) $entry->id, 'label' => 'Répétition', 'is_available' => true],
            ], ''),
        ]);
        $this->assertSame([null], $this->storedDates($message));
    }

    public function test_an_impossible_date_is_refused(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2026-02-31']);

        $this->assertNotFoundAt(0);
    }

    public function test_a_removed_date_is_refused(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $this->cancel($entry, '2030-07-16');
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-16']);

        $this->assertNotFoundAt(0);
    }

    public function test_a_date_that_is_not_an_occurrence_is_refused(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-17']);

        $this->assertNotFoundAt(0);
    }

    public function test_a_one_off_with_another_date_is_refused(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->oneOff($space, $viewer, '2030-07-06 18:00:00', null, null);
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-07']);

        $this->assertNotFoundAt(0);
    }

    public function test_only_an_agenda_target_takes_a_date(): void
    {
        [$space, $viewer] = $this->band();
        $task = TaskFactory::new()->create(['bandSpace' => $space, 'title' => 'Réparer l\'ampli']);
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['task-' . $task->id . '@2030-07-16']);

        $this->assertNotFoundAt(0);
    }

    /** A message holds one card per entry, so a second date of it is a duplicate, not a second card. */
    public function test_two_dates_of_one_entry_are_a_duplicate(): void
    {
        [$space, $viewer] = $this->band();
        $entry = $this->weekly($space, $viewer);
        $this->channelOf($space);

        $this->client->loginUser($viewer);
        $this->post($space, ['agenda-' . $entry->id . '@2030-07-16', 'agenda-' . $entry->id . '@2030-07-23']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidChatAttachmentsValidator::DUPLICATE_ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'attachments[1]',
                    'message' => 'Cet élément est déjà référencé dans ce message',
                    'code' => ValidChatAttachmentsValidator::DUPLICATE_ERROR_CODE,
                ],
            ],
            'detail' => 'attachments[1]: Cet élément est déjà référencé dans ce message',
            'type' => '/validation_errors/' . ValidChatAttachmentsValidator::DUPLICATE_ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'attachments[1]: Cet élément est déjà référencé dans ce message',
        ]);
    }

    private function assertNotFoundAt(int $index): void
    {
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidChatAttachmentsValidator::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'attachments[' . $index . ']',
                    'message' => 'Cet élément est introuvable dans ce Band Space',
                    'code' => ValidChatAttachmentsValidator::ERROR_CODE,
                ],
            ],
            'detail' => 'attachments[' . $index . ']: Cet élément est introuvable dans ce Band Space',
            'type' => '/validation_errors/' . ValidChatAttachmentsValidator::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'attachments[' . $index . ']: Cet élément est introuvable dans ce Band Space',
        ]);
    }

    /**
     * Three active members: the viewer first.
     *
     * @param array<string, mixed> $spaceAttributes
     *
     * @return array{BandSpace, User, BandSpaceMembership, BandSpaceMembership}
     */
    private function band(array $spaceAttributes = []): array
    {
        $space = BandSpaceFactory::new()->create($spaceAttributes);
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $viewerMembership = BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        $bassiste = BandSpaceMembershipFactory::new([
            'bandSpace' => $space,
            'user' => UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']),
        ])->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $space,
            'user' => UserFactory::new()->asBaseUser()->create(['username' => 'chanteur', 'email' => 'chanteur@test.com']),
        ])->create();

        return [$space, $viewer, $viewerMembership, $bassiste];
    }

    private function oneOff(BandSpace $space, User $creator, string $start, ?string $end, ?string $location): AgendaEntry
    {
        return AgendaEntryFactory::new([
            'bandSpace' => $space,
            'creator' => $creator,
            'title' => 'Répète',
            'eventDatetime' => $this->utc($start),
            'endDatetime' => $end !== null ? $this->utc($end) : null,
            'location' => $location,
        ])->create();
    }

    /** Every Tuesday of July and August 2030, 18:00 to 20:00 UTC: no clock change inside it. */
    private function weekly(BandSpace $space, User $creator): AgendaEntry
    {
        return AgendaEntryFactory::new([
            'bandSpace' => $space,
            'creator' => $creator,
            'title' => 'Répétition',
            'eventDatetime' => $this->utc('2030-07-02 18:00:00'),
            'endDatetime' => $this->utc('2030-07-02 20:00:00'),
            'recurrenceFrequency' => AgendaRecurrenceFrequency::Weekly,
            'recurrenceUntilDate' => new DateTimeImmutable('2030-08-31'),
        ])->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function upcomingSeriesCard(AgendaEntry $entry): array
    {
        return $this->card($entry, 'Répétition', [
            'occurrence_date' => '2030-07-16',
            'starts_at' => '2030-07-16T18:00:00+00:00',
            'ends_at' => '2030-07-16T20:00:00+00:00',
            'is_all_day' => false,
            'location' => null,
            'status' => 'upcoming',
            'asks_availability' => true,
            'can_answer' => true,
            'my_answer' => null,
            'totals' => ['yes' => 0, 'no' => 0, 'absent' => 0, 'pending' => 3],
        ]);
    }

    private function cancel(AgendaEntry $entry, string $day): void
    {
        $cancelled = new AgendaEntryException();
        $cancelled->agendaEntry = $entry;
        $cancelled->occurrenceDate = new DateTimeImmutable($day);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($cancelled);
        $entityManager->flush();
        // The entry the request would find still holds the empty collection the factory built.
        $entityManager->clear();
    }

    private function answer(AgendaEntry $entry, string $day, BandSpaceMembership $membership, AvailabilityAnswer $answer): void
    {
        AgendaEntryAvailabilityFactory::new([
            'agendaEntry' => $entry,
            'membership' => $membership,
            'occurrenceDate' => new DateTimeImmutable($day),
            'answer' => $answer,
        ])->create();
    }

    private function messageWith(BandSpace $space, User $author, AgendaEntry $entry, ?string $storedDate): Message
    {
        $message = MessageFactory::new([
            'thread' => $this->channelOf($space),
            'author' => $author,
            'content' => 'regarde',
            'creationDatetime' => new \DateTimeImmutable('2026-12-20 10:00:00'),
        ])->create();
        MessageAttachmentFactory::new([
            'message' => $message,
            'targetType' => BandSpaceSearchResultType::Agenda,
            'targetId' => (string) $entry->id,
            'label' => $entry->title,
            'agendaOccurrenceDate' => $storedDate !== null ? new DateTimeImmutable($storedDate) : null,
        ])->create();

        return $message;
    }

    private function channelOf(BandSpace $space): MessageThread
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(MessageThread::class)->findOneBy(['bandSpace' => (string) $space->id])
            ?? MessageThreadFactory::new()->forBandSpace($space)->create();
    }

    private function onlyMessageOf(MessageThread $channel): Message
    {
        $message = self::getContainer()->get(MessageRepository::class)->findOneBy(['thread' => $channel->id]);
        $this->assertNotNull($message);

        return $message;
    }

    /**
     * @return list<string|null>
     */
    private function storedDates(Message $message): array
    {
        $rows = self::getContainer()->get(MessageAttachmentRepository::class)->findByMessageIds([(string) $message->id]);

        return array_column($rows[(string) $message->id] ?? [], 'agendaOccurrenceDate');
    }

    /**
     * @param array<string, mixed> $agenda
     *
     * @return array<string, mixed>
     */
    private function card(AgendaEntry $entry, string $label, array $agenda): array
    {
        return [
            'type' => 'agenda',
            'target_id' => (string) $entry->id,
            'label' => $label,
            'is_available' => true,
            'agenda' => $agenda,
        ];
    }

    /**
     * @param list<array<string, mixed>> $attachments
     *
     * @return array<string, mixed>
     */
    private function expectedList(BandSpace $space, User $author, Message $message, array $attachments, string $content = 'regarde'): array
    {
        return [
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [$this->expectedMessage($space, $author, $message, $attachments, $content)],
        ];
    }

    /**
     * @param list<array<string, mixed>> $attachments
     *
     * @return array<string, mixed>
     */
    private function expectedMessage(BandSpace $space, User $author, Message $message, array $attachments, string $content): array
    {
        return [
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $author->id,
            'author_username' => $author->username,
            'author_display_name' => $author->username,
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => $content,
            'creation_datetime' => $message->creationDatetime->format('c'),
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => $content,
            'reactions' => [],
            'attachments' => $attachments,
        ];
    }

    /**
     * @param list<string> $attachments
     */
    private function post(BandSpace $space, array $attachments): void
    {
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $space->id . '/chat/messages',
            ['content' => '', 'attachments' => $attachments],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );
    }

    private function utc(string $datetime): DateTimeImmutable
    {
        return new DateTimeImmutable($datetime, new DateTimeZone('UTC'));
    }
}
