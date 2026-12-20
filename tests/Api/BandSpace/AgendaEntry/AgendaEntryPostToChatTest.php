<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\AgendaEntry;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Mercure\MercureTopic;
use App\Messenger\SendPushNotification;
use App\Repository\BandSpace\AgendaEntryRepository;
use App\Repository\Message\MessageAttachmentRepository;
use App\Repository\Message\MessageRepository;
use App\Service\Procedure\Message\MessageSenderProcedure;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Envelope;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * « Envoyer dans la discussion » when creating an event (#1548).
 */
#[ResetDatabase]
class AgendaEntryPostToChatTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array HEADERS = [
        'CONTENT_TYPE' => 'application/ld+json',
        'HTTP_ACCEPT' => 'application/ld+json',
    ];

    public function test_a_one_off_posted_to_the_chat_leaves_its_card_from_the_creator(): void
    {
        [$space, $channel, $creator, $alice, $bob] = $this->band();

        $this->client->loginUser($creator);
        $this->create($space, ['title' => 'Concert', 'eventDatetime' => '2030-07-06T18:00:00+00:00', 'post_to_chat' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = $this->onlyEntryOf($space);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $space->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => (string) $space->id,
            'title' => 'Concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '2030-07-06T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $creator->id,
            'creator_username' => 'batteur',
            'creator_display_name' => 'batteur',
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $message = $this->onlyMessageOf($channel);
        $this->assertSame([(string) $creator->id, ''], [(string) $message->author->id, $message->content]);
        $this->assertSame(
            [['type' => BandSpaceSearchResultType::Agenda, 'targetId' => (string) $entry->id, 'label' => 'Concert', 'agendaOccurrenceDate' => null]],
            $this->attachmentsOf($message),
        );

        // One notice for one act: the agenda's push, and no chat push for the message that carries it.
        $this->assertSame($this->agendaPushesFor($alice, $bob), $this->queuedPushes());

        // The message behaves as any other: every member's chat refetches, and it counts as unread.
        $this->assertSame(
            $this->sortedTopicsOf($creator, $alice, $bob),
            $this->chatSignalTopics($space, $channel),
        );
        $messageRepository = self::getContainer()->get(MessageRepository::class);
        $this->assertSame([(string) $space->id => 1], $messageRepository->countUnreadChannelsForUser($alice));
        $this->assertSame([], $messageRepository->countUnreadChannelsForUser($creator));
    }

    public function test_a_series_posted_to_the_chat_names_its_first_date(): void
    {
        [$space, $channel, $creator] = $this->band();

        $this->client->loginUser($creator);
        $this->create($space, [
            'title' => 'Répétition',
            'eventDatetime' => '2030-07-02T18:00:00+00:00',
            'recurrenceFrequency' => 'weekly',
            'recurrenceUntilDate' => '2030-08-31',
            'post_to_chat' => true,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = $this->onlyEntryOf($space);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $space->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => (string) $space->id,
            'title' => 'Répétition',
            'description' => null,
            'location' => null,
            'event_datetime' => '2030-07-02T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => 'weekly',
            'recurrence_until_date' => '2030-08-31',
            'recurrence_monthly_mode' => null,
            'creator_id' => $creator->id,
            'creator_username' => 'batteur',
            'creator_display_name' => 'batteur',
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $this->assertSame(
            [['type' => BandSpaceSearchResultType::Agenda, 'targetId' => (string) $entry->id, 'label' => 'Répétition', 'agendaOccurrenceDate' => '2030-07-02']],
            $this->attachmentsOf($this->onlyMessageOf($channel)),
        );
    }

    /** What every installed app build sends: the entry, and nothing in the chat. */
    public function test_without_the_field_nothing_is_posted(): void
    {
        [$space, $channel, $creator, $alice, $bob] = $this->band();

        $this->client->loginUser($creator);
        $this->create($space, ['title' => 'Concert', 'eventDatetime' => '2030-07-06T18:00:00+00:00']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = $this->onlyEntryOf($space);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $space->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => (string) $space->id,
            'title' => 'Concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '2030-07-06T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $creator->id,
            'creator_username' => 'batteur',
            'creator_display_name' => 'batteur',
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->countForThread($channel));
        $this->assertSame($this->agendaPushesFor($alice, $bob), $this->queuedPushes());
    }

    /** Another channel (#1013) never takes the card, even when it is the space's only one. */
    public function test_only_the_general_channel_takes_the_card(): void
    {
        [$space, $other, $creator] = $this->band(channelName: 'Concerts');

        $this->client->loginUser($creator);
        $this->create($space, ['title' => 'Concert', 'eventDatetime' => '2030-07-06T18:00:00+00:00', 'post_to_chat' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = $this->onlyEntryOf($space);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $space->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => (string) $space->id,
            'title' => 'Concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '2030-07-06T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $creator->id,
            'creator_username' => 'batteur',
            'creator_display_name' => 'batteur',
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->countForThread($other));
    }

    public function test_an_invalid_create_posts_nothing(): void
    {
        [$space, $channel, $creator] = $this->band();

        $this->client->loginUser($creator);
        $this->create($space, ['title' => '', 'eventDatetime' => '2030-07-06T18:00:00+00:00', 'post_to_chat' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'title',
                    'message' => 'Indique un titre',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'detail' => 'title: Indique un titre',
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'title' => 'An error occurred',
            'description' => 'title: Indique un titre',
        ]);
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->countForThread($channel));
    }

    public function test_a_create_in_a_space_pending_deletion_posts_nothing(): void
    {
        [$space, $channel, $creator] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+30 days')]);

        $this->client->loginUser($creator);
        $this->create($space, ['title' => 'Concert', 'eventDatetime' => '2030-07-06T18:00:00+00:00', 'post_to_chat' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
        ]);
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->countForThread($channel));
    }

    /**
     * The entry is committed before the post, so a failed post is logged and the create still stands, even
     * with the entity manager closed, as a send that fails inside its transaction leaves it.
     */
    public function test_a_failed_post_still_creates_the_entry(): void
    {
        [$space, $channel, $creator, $alice, $bob] = $this->band();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $sender = $this->createMock(MessageSenderProcedure::class);
        $sender->expects($this->once())->method('processByThread')->willReturnCallback(
            static function () use ($entityManager): never {
                $entityManager->close();
                throw new \RuntimeException('The chat is down');
            },
        );
        self::getContainer()->set(MessageSenderProcedure::class, $sender);

        $this->client->loginUser($creator);
        $this->create($space, ['title' => 'Concert', 'eventDatetime' => '2030-07-06T18:00:00+00:00', 'post_to_chat' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        // The request closed the manager the test shares; a fresh one reads what was committed.
        self::getContainer()->get('doctrine')->resetManager();
        $freshManager = self::getContainer()->get(EntityManagerInterface::class);
        $space = $freshManager->find(BandSpace::class, $space->id);
        $channel = $freshManager->find(MessageThread::class, $channel->id);
        $entry = $this->onlyEntryOf($space);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $space->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => (string) $space->id,
            'title' => 'Concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '2030-07-06T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $creator->id,
            'creator_username' => 'batteur',
            'creator_display_name' => 'batteur',
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->countForThread($channel));
        $this->assertSame($this->agendaPushesFor($alice, $bob), $this->queuedPushes());
    }

    /**
     * The creator and two other active members, and the space's channel, « Général » unless named.
     *
     * @param array<string, mixed> $spaceAttributes
     *
     * @return array{BandSpace, MessageThread, User, User, User}
     */
    private function band(array $spaceAttributes = [], string $channelName = MessageThread::DEFAULT_CHANNEL_NAME): array
    {
        $space = BandSpaceFactory::new()->create(['name' => 'The Rockers', ...$spaceAttributes]);
        $creator = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $alice = UserFactory::new()->asBaseUser()->create(['username' => 'alice', 'email' => 'alice@test.com']);
        $bob = UserFactory::new()->asBaseUser()->create(['username' => 'bob', 'email' => 'bob@test.com']);
        foreach ([$creator, $alice, $bob] as $user) {
            BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $user])->create();
        }

        return [$space, MessageThreadFactory::new()->forBandSpace($space, $channelName)->create(), $creator, $alice, $bob];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function create(BandSpace $space, array $body): void
    {
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/agenda-entries', $body, self::HEADERS);
    }

    private function onlyEntryOf(BandSpace $space): AgendaEntry
    {
        $entries = self::getContainer()->get(AgendaEntryRepository::class)->findByBandSpace($space);
        $this->assertCount(1, $entries);

        return $entries[0];
    }

    private function onlyMessageOf(MessageThread $channel): Message
    {
        $messages = self::getContainer()->get(MessageRepository::class)->findBy(['thread' => $channel->id]);
        $this->assertCount(1, $messages);

        return $messages[0];
    }

    /**
     * @return list<array{type: BandSpaceSearchResultType, targetId: string, label: string, agendaOccurrenceDate: string|null}>
     */
    private function attachmentsOf(Message $message): array
    {
        $rows = self::getContainer()->get(MessageAttachmentRepository::class)->findByMessageIds([(string) $message->id]);

        return $rows[(string) $message->id] ?? [];
    }

    /**
     * @return list<array{string, string}> user id and push type, sorted
     */
    private function agendaPushesFor(User ...$recipients): array
    {
        $pushes = array_map(static fn (User $user): array => [(string) $user->id, 'band_space_agenda_entry_created'], $recipients);
        sort($pushes);

        return $pushes;
    }

    /**
     * @return list<array{string, string}> user id and push type, sorted
     */
    private function queuedPushes(): array
    {
        $pushes = array_map(
            static function (Envelope $envelope): array {
                /** @var SendPushNotification $push */
                $push = $envelope->getMessage();

                return [$push->userId, $push->data['type'] ?? ''];
            },
            self::getQueuedMessages('async'),
        );
        sort($pushes);

        return $pushes;
    }

    /**
     * @return list<string>
     */
    private function sortedTopicsOf(User ...$users): array
    {
        $topics = array_map(static fn (User $user): string => MercureTopic::userNotifications((string) $user->id), $users);
        sort($topics);

        return $topics;
    }

    /**
     * The topics of the one private chat signal published for this channel.
     *
     * @return list<string>
     */
    private function chatSignalTopics(BandSpace $space, MessageThread $channel): array
    {
        $tag = json_encode(['type' => 'band_space_message', 'band_space_id' => (string) $space->id, 'thread_id' => (string) $channel->id]);
        $updates = array_values(array_filter(
            self::getContainer()->get(RecordingHub::class)->updates,
            static fn (Update $update): bool => $update->getData() === $tag,
        ));
        $this->assertCount(1, $updates);
        $this->assertTrue($updates[0]->isPrivate());

        $topics = $updates[0]->getTopics();
        sort($topics);

        return $topics;
    }
}
