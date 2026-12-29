<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\ApiResource\BandSpace\Chat\ChatPollClose;
use App\ApiResource\BandSpace\Chat\ChatPollOptionCreate;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\MessageThread;
use App\Enum\BandSpace\MembershipStatus;
use App\Enum\BandSpace\Role;
use App\Procedure\BandSpace\ChatPollProcedure;
use App\Repository\Message\ChatPollRepository;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * What a departure does to the polls of the chat (#1644), whichever of the three ways it happens. The
 * membership row survives, so nothing but the explicit call takes the votes back.
 */
#[ResetDatabase]
class ChatPollDepartureTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    /** @return iterable<string, array{string}> */
    public static function departures(): iterable
    {
        yield 'leaving' => ['leave'];
        yield 'being removed' => ['kick'];
        yield 'deleting the account' => ['delete_account'];
    }

    #[DataProvider('departures')]
    public function test_a_departure_takes_the_votes_out_of_open_polls_only(string $departure): void
    {
        [$space, $channel, $chanteuse, $batteur, $bassiste] = $this->bandWithAdmin();
        $open = $this->poll($channel, $chanteuse, ['allowsMultiple' => true], votes: [0 => [$chanteuse, $batteur], 1 => [$batteur]]);
        $closed = $this->poll($channel, $chanteuse, ['closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')], votes: [0 => [$chanteuse, $batteur]]);
        $unanswered = $this->poll($channel, $chanteuse, votes: [1 => [$bassiste]]);
        $otherSpace = BandSpaceFactory::new()->create();
        $elsewhere = $this->poll(MessageThreadFactory::new()->forBandSpace($otherSpace)->create(), $this->member($otherSpace, 'voisin', 1), votes: [0 => [$batteur]]);

        $this->depart($departure, $space, $batteur, $chanteuse);

        $this->assertSame(['Nuit blanche' => ['chanteuse'], 'Le phare' => []], $this->votesInDatabase($open));
        $this->assertCount(2, $this->votesInDatabase($closed)['Nuit blanche']);
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => ['bassiste']], $this->votesInDatabase($unanswered));
        $this->assertCount(1, $this->votesInDatabase($elsewhere)['Nuit blanche']);
        // Told for the poll that lost a vote, and for no other.
        $this->assertSame([(string) $open->message->id], $this->signalledMessageIds());
    }

    #[DataProvider('departures')]
    public function test_the_departure_of_the_last_one_awaited_shows_the_results(string $departure): void
    {
        [$space, $channel, $chanteuse, $batteur, $bassiste] = $this->bandWithAdmin();
        $awaited = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse], 1 => [$bassiste]]);
        $stillWaiting = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse]]);
        self::mockTime('2026-09-12 09:00:00');

        $this->depart($departure, $space, $batteur, $chanteuse);

        $this->assertEquals(new \DateTimeImmutable('2026-09-12 09:00:00'), $this->reloaded($awaited)->resultsShownDatetime);
        $this->assertNull($this->reloaded($stillWaiting)->resultsShownDatetime);
        $this->assertSame([(string) $awaited->message->id], $this->signalledMessageIds());
    }

    /**
     * With an earlier read in the same transaction, a vote committed while the lock was awaited would be
     * missed. Two connections would show it, and the tests have one.
     */
    #[DataProvider('departures')]
    public function test_the_polls_are_locked_before_anything_is_read(string $departure): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->bandWithAdmin();
        $this->poll($channel, $chanteuse, votes: [0 => [$batteur]]);

        $this->client->enableProfiler();
        $this->depart($departure, $space, $batteur, $chanteuse);

        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile);
        $queries = array_column($profile->getCollector('db')->getQueries()['default'], 'sql');
        $lock = array_find_key($queries, static fn (string $sql): bool => preg_match('/FROM chat_poll\b.*FOR UPDATE$/', $sql) === 1);
        $this->assertNotNull($lock);
        $this->assertSame('"START TRANSACTION"', $queries[$lock - 1]);
    }

    /** @return iterable<string, array{\Closure(ChatPollProcedure, ChatPoll, BandSpaceMembership): mixed}> */
    public static function writes(): iterable
    {
        yield 'a vote' => [static fn (ChatPollProcedure $procedure, ChatPoll $poll, BandSpaceMembership $leaver): bool => $procedure->vote($poll->message, $leaver, [$poll->optionIds()[0]])];
        $answer = new ChatPollOptionCreate();
        $answer->label = 'Aube';
        yield 'an added answer' => [static fn (ChatPollProcedure $procedure, ChatPoll $poll, BandSpaceMembership $leaver) => $procedure->addOption($poll->message, $leaver, $answer)];
        yield 'a closing' => [static fn (ChatPollProcedure $procedure, ChatPoll $poll, BandSpaceMembership $leaver) => $procedure->close($poll->message, $leaver, new ChatPollClose())];
        yield 'results shown' => [static fn (ChatPollProcedure $procedure, ChatPoll $poll, BandSpaceMembership $leaver): bool => $procedure->showResults($poll->message, $leaver)];
    }

    #[DataProvider('writes')]
    public function test_a_member_who_left_while_their_write_was_waiting_is_refused(\Closure $write): void
    {
        [, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);
        // Behind the entity's back, which still says active, as the one checked before the lock does.
        self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('UPDATE ' . BandSpaceMembership::class . ' membership SET membership.status = :status WHERE membership.id = :id')
            ->execute(['status' => MembershipStatus::Left, 'id' => $batteur->id]);

        try {
            $write(self::getContainer()->get(ChatPollProcedure::class), $poll, $batteur);
            $this->fail('A former member wrote to the poll.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertSame('band_space.not_member', $exception->getMessage());
        }

        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    private function depart(string $departure, BandSpace $space, BandSpaceMembership $leaver, BandSpaceMembership $admin): void
    {
        if ($departure === 'kick') {
            $this->client->loginUser($admin->user);
            $this->client->request('DELETE', '/api/band_spaces/' . $space->id . '/members/' . $leaver->id, [], [], self::HEADERS);
        } elseif ($departure === 'leave') {
            $this->client->loginUser($leaver->user);
            $this->client->request('POST', '/api/band_spaces/' . $space->id . '/leave', [], [], self::HEADERS);
        } else {
            $this->client->loginUser($leaver->user);
            $this->client->jsonRequest('POST', '/api/users/delete_account', ['password' => 'password'], self::HEADERS);
        }

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
    }

    private function reloaded(ChatPoll $poll): ChatPoll
    {
        $reloaded = self::getContainer()->get(ChatPollRepository::class)->find($poll->id);
        $this->assertInstanceOf(ChatPoll::class, $reloaded);

        return $reloaded;
    }

    /** @return list<string> the messages the band was told a poll change about */
    private function signalledMessageIds(): array
    {
        $messageIds = [];
        foreach (self::getContainer()->get(RecordingHub::class)->updates as $update) {
            $signal = json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR);
            if (($signal['change'] ?? null) === 'poll') {
                $messageIds[] = $signal['message_id'];
            }
        }

        return $messageIds;
    }

    /** @return array{BandSpace, MessageThread, BandSpaceMembership, BandSpaceMembership, BandSpaceMembership} */
    private function bandWithAdmin(): array
    {
        [$space, $channel, $admin, $batteur] = $this->band();
        $admin->role = Role::Admin;

        return [$space, $channel, $admin, $batteur, $this->member($space, 'bassiste', 3)];
    }
}
