<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Date\AgendaSlot;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Entity\Message\ChatPollVote;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Enum\BandSpace\MembershipStatus;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\ChatPollFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;

/**
 * What the tests of the chat's polls (#1644) share: a band, polls with votes, and the message each
 * endpoint answers with.
 */
abstract class ChatPollTestCase extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    /** The slots of datePoll(), as they are labelled. */
    protected const string FRIDAY = 'vendredi 8 janvier, 19:00 → 23:00';
    protected const string SATURDAY = 'samedi 9 janvier, 14:00 → 18:00';
    protected const array HEADERS = ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'];

    /**
     * The least a poll takes: a space, its channel and two members.
     *
     * @param array<string, mixed> $attributes the space's own
     *
     * @return array{BandSpace, MessageThread, BandSpaceMembership, BandSpaceMembership}
     */
    protected function band(array $attributes = []): array
    {
        $space = BandSpaceFactory::new()->create($attributes);

        return [
            $space,
            MessageThreadFactory::new()->forBandSpace($space)->create(),
            $this->member($space, 'chanteuse', 1),
            $this->member($space, 'batteur', 2),
        ];
    }

    /** Members join a day apart, which is the order the payload lists them in. */
    protected function member(BandSpace $space, string $username, int $joinedOnDay, MembershipStatus $status = MembershipStatus::Active): BandSpaceMembership
    {
        return BandSpaceMembershipFactory::new([
            'bandSpace' => $space,
            'user' => UserFactory::new()->asBaseUser()->create(['username' => $username, 'email' => $username . '@test.com']),
            'status' => $status,
            'creationDatetime' => new \DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $joinedOnDay)),
        ])->create();
    }

    /**
     * @param array<string, mixed>                    $attributes the poll's own
     * @param list<string>                            $labels
     * @param array<int, list<BandSpaceMembership>>   $votes option position => who chose it
     */
    protected function poll(
        MessageThread $channel,
        BandSpaceMembership $author,
        array $attributes = [],
        array $labels = ['Nuit blanche', 'Le phare'],
        array $votes = [],
        string $question = 'On enregistre quoi en premier ?',
        string $creationDatetime = '2026-09-10 20:00:00',
    ): ChatPoll {
        return $this->pollFrom(ChatPollFactory::new($attributes)->withOptions(...$labels), $channel, $author, $votes, $question, $creationDatetime);
    }

    /**
     * A date poll (#1646), by default on the evenings of 8 and 9 January 2027.
     *
     * @param array<string, mixed>                  $attributes the poll's own
     * @param array<string, AgendaSlot>|null        $slots label => slot
     * @param array<int, list<BandSpaceMembership>> $votes option position => who chose it, « Aucune ne me va » last
     */
    protected function datePoll(
        MessageThread $channel,
        BandSpaceMembership $author,
        array $attributes = [],
        ?array $slots = null,
        array $votes = [],
        string $question = 'Enregistrement : Nuit blanche',
        string $creationDatetime = '2026-12-27 20:00:00',
    ): ChatPoll {
        $slots ??= [
            self::FRIDAY => self::slot('2027-01-08T19:00:00+01:00', '2027-01-08T23:00:00+01:00'),
            self::SATURDAY => self::slot('2027-01-09T14:00:00+01:00', '2027-01-09T18:00:00+01:00'),
        ];

        return $this->pollFrom(ChatPollFactory::new($attributes)->withSlots($slots), $channel, $author, $votes, $question, $creationDatetime);
    }

    protected static function slot(string $start, ?string $end = null, bool $isAllDay = false): AgendaSlot
    {
        return new AgendaSlot(new \DateTimeImmutable($start), $end === null ? null : new \DateTimeImmutable($end), $isAllDay);
    }

    /**
     * What a date poll adds to an answer, a slot in the evening of 8 January 2027 unless said otherwise.
     *
     * @param array<string, mixed> $slot
     *
     * @return array{is_none: false, slot: array<string, mixed>}
     */
    protected static function expectedSlot(array $slot = []): array
    {
        return ['is_none' => false, 'slot' => $slot + [
            'start_datetime' => '2027-01-08T18:00:00+00:00',
            'end_datetime' => '2027-01-08T22:00:00+00:00',
            'is_all_day' => false,
            'is_past' => false,
            'is_kept' => false,
            'absent' => [],
        ]];
    }

    /** @return list<string> a date poll's answers as they are read: by date, « Aucune ne me va » last */
    protected function orderedIds(ChatPoll $poll): array
    {
        return array_map(static fn (ChatPollOption $option): string => (string) $option->id, $poll->orderedOptions());
    }

    /** @param array<int, list<BandSpaceMembership>> $votes option position => who chose it */
    private function pollFrom(ChatPollFactory $factory, MessageThread $channel, BandSpaceMembership $author, array $votes, string $question, string $creationDatetime): ChatPoll
    {
        $message = MessageFactory::new([
            'thread' => $channel,
            'author' => $author->user,
            'content' => $question,
            'creationDatetime' => new \DateTimeImmutable($creationDatetime),
        ])->create();
        $poll = $factory->create(['message' => $message]);

        foreach ($votes as $position => $voters) {
            $option = $poll->options[$position];
            foreach ($voters as $voter) {
                $option->votes->add(new ChatPollVote($option, $voter));
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $poll;
    }

    /**
     * The `$votes` of poll() when only their number matters: each answer is chosen by the first of the members.
     *
     * @param list<BandSpaceMembership> $members
     * @param array<int, int>           $voteCounts option position => how many chose it
     *
     * @return array<int, list<BandSpaceMembership>>
     */
    protected static function votesOf(array $members, array $voteCounts): array
    {
        return array_map(static fn (int $count): array => array_slice($members, 0, $count), $voteCounts);
    }

    protected function url(BandSpace $space, Message $message, string $path = ''): string
    {
        return '/api/band_spaces/' . $space->id . '/chat/messages/' . $message->id . $path;
    }

    /** @param list<string> $optionIds */
    protected function vote(BandSpace $space, ChatPoll $poll, array $optionIds): void
    {
        $this->client->jsonRequest('PUT', $this->url($space, $poll->message, '/poll/votes'), ['option_ids' => $optionIds], self::HEADERS);
    }

    protected function addOption(BandSpace $space, ChatPoll $poll, string $label): void
    {
        $this->client->jsonRequest('POST', $this->url($space, $poll->message, '/poll/options'), ['label' => $label], self::HEADERS);
    }

    /**
     * Read in the database rather than off the entity the request may have left in memory.
     *
     * @return array<string, list<string>> label => the usernames that chose it, by position then username
     */
    protected function votesInDatabase(ChatPoll $poll): array
    {
        $rows = self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('SELECT answer.label, user.username FROM ' . ChatPollOption::class . ' answer LEFT JOIN answer.votes vote LEFT JOIN vote.membership membership LEFT JOIN membership.user user WHERE answer.poll = :poll ORDER BY answer.position ASC, user.username ASC')
            ->setParameter('poll', $poll->id)
            ->getArrayResult();

        $votes = [];
        foreach ($rows as $row) {
            $votes[$row['label']] ??= [];
            if ($row['username'] !== null) {
                $votes[$row['label']][] = $row['username'];
            }
        }

        return $votes;
    }

    /** @return array<string, mixed> */
    protected function responseBody(): array
    {
        return $this->getResponseAsArray();
    }

    /** @return array{id: string, display_name: string, profile_picture_url: null} */
    protected function expectedMember(BandSpaceMembership $membership): array
    {
        return ['id' => (string) $membership->user->id, 'display_name' => $membership->user->username, 'profile_picture_url' => null];
    }

    /**
     * Null and zero are equal to assertJsonEquals(), and here they are the difference between a hidden
     * result and « nobody ».
     *
     * @param array<string, mixed> $poll as the API answered it
     */
    protected function assertResultsAreLeftOut(array $poll): void
    {
        $this->assertTrue($poll['are_results_hidden']);
        $this->assertNotSame([], $poll['options']);
        foreach ($poll['options'] as $option) {
            $this->assertNull($option['vote_count']);
            $this->assertNull($option['voters']);
        }
    }

    /**
     * @return array{'@context': string, '@id': string, '@type': string, title: string, detail: string, status: int, type: string, description: string}
     */
    protected function expectedError(int $status, string $detail): array
    {
        return [
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/' . $status,
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => $detail,
            'status' => $status,
            'type' => '/errors/' . $status,
            'description' => $detail,
        ];
    }

    /** @return array<string, mixed> */
    protected function expectedViolation(string $propertyPath, string $message, string $code): array
    {
        return [
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . $code,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [['propertyPath' => $propertyPath, 'message' => $message, 'code' => $code]],
            'detail' => $propertyPath . ': ' . $message,
            'type' => '/validation_errors/' . $code,
            'title' => 'An error occurred',
            'description' => $propertyPath . ': ' . $message,
        ];
    }

    /**
     * @param array<string, mixed>|null $poll
     * @param array<string, mixed>|null $pollResult
     *
     * @return array<string, mixed>
     */
    protected function expectedMessage(Message $message, BandSpace $space, ?array $poll, ?array $pollResult = null): array
    {
        return [
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $message->author->id,
            'author_username' => $message->author->username,
            'author_display_name' => $message->author->username,
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => $message->content,
            'creation_datetime' => $message->creationDatetime->format('c'),
            'reactions' => [],
            'attachments' => [],
            'image' => null,
            'voice_note' => null,
            'reply_to' => null,
            'poll' => $poll,
            'poll_result' => $pollResult,
            'update_datetime' => null,
            'editable_content' => null,
            'is_deleted' => false,
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
        ];
    }

    /** @return list<string> the reads whose main table is this one */
    protected function queriesReading(string $table): array
    {
        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile, 'The profiler must be enabled to inspect the queries.');

        return array_values(array_filter(
            array_column($profile->getCollector('db')->getQueries()['default'] ?? [], 'sql'),
            static fn (string $sql): bool => preg_match('/\bFROM ' . $table . '\b/', $sql) === 1,
        ));
    }
}
