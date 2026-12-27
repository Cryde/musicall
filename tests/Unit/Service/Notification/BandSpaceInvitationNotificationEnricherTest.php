<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use App\ApiResource\Notification\UserNotification;
use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\User;
use App\Repository\BandSpace\BandSpaceInvitationRepository;
use App\Service\Notification\Enricher\BandSpaceInvitationNotificationEnricher;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class BandSpaceInvitationNotificationEnricherTest extends TestCase
{
    #[DataProvider('expirationsAroundNow')]
    public function test_a_pending_invitation_reads_as_expired_once_its_expiration_has_passed(string $expiration, string $status): void
    {
        $invitation = new BandSpaceInvitation();
        $invitation->token = 'inv-token';
        $invitation->expirationDatetime = new DateTimeImmutable($expiration);
        $repository = $this->createStub(BandSpaceInvitationRepository::class);
        $repository->method('findByTokens')->willReturn([$invitation]);
        $notification = new UserNotification();
        $notification->payload = ['invitation_token' => 'inv-token'];

        $enricher = new BandSpaceInvitationNotificationEnricher($repository, new MockClock('2026-06-15 10:00:00'));
        $enricher->enrich([$notification], new User());

        self::assertSame(['invitation_token' => 'inv-token', 'invitation_status' => $status], $notification->payload);
    }

    /** @return iterable<string, array{string, string}> */
    public static function expirationsAroundNow(): iterable
    {
        yield 'expired a second ago' => ['2026-06-15 09:59:59', 'expired'];
        yield 'expires right now' => ['2026-06-15 10:00:00', 'pending'];
        yield 'expires in a second' => ['2026-06-15 10:00:01', 'pending'];
    }
}
