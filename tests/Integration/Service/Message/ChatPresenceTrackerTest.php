<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Message;

use App\Entity\BandSpace\BandSpace;
use App\Entity\User;
use App\Service\Message\ChatPresenceTracker;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Two heartbeats at two moments, which an API test cannot send: it authenticates one request. */
#[ResetDatabase]
class ChatPresenceTrackerTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    #[DataProvider('secondsSinceTheHeartbeat')]
    public function test_a_member_is_online_for_75_seconds_after_a_heartbeat(int $seconds, bool $isOnline): void
    {
        self::bootKernel();
        $space = BandSpaceFactory::new()->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        $drummer = $this->member($space, 'batteur');
        $bassist = $this->member($space, 'bassiste');
        $tracker = self::getContainer()->get(ChatPresenceTracker::class);

        $clock = self::mockTime('2026-06-15 10:00:00');
        $tracker->beat($channel, $bassist, 'onglet-un');
        $clock->sleep($seconds);

        $this->assertSame($isOnline ? [(string) $bassist->id] : [], $tracker->beat($channel, $drummer, 'onglet-un'));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function secondsSinceTheHeartbeat(): iterable
    {
        yield 'a second before the limit' => [74, true];
        yield 'at the limit' => [75, false];
        yield 'a second after the limit' => [76, false];
    }

    private function member(BandSpace $space, string $username): User
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => $username, 'email' => $username . '@test.com']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $user])->create();

        return $user;
    }
}
