<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\BandSpace;

use App\Entity\BandSpace\BandSpaceInvitation;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class BandSpaceInvitationTest extends TestCase
{
    use ClockSensitiveTrait;

    public function test_a_new_invitation_expires_seven_days_after_its_creation(): void
    {
        self::mockTime('2026-06-15 10:00:00');

        $invitation = new BandSpaceInvitation();

        self::assertSame('2026-06-15 10:00:00', $invitation->creationDatetime->format('Y-m-d H:i:s'));
        self::assertSame('2026-06-22 10:00:00', $invitation->expirationDatetime->format('Y-m-d H:i:s'));
    }

    #[DataProvider('momentsAroundTheExpiration')]
    public function test_an_invitation_is_expired_once_its_expiration_has_passed(string $now, bool $isExpired): void
    {
        $invitation = new BandSpaceInvitation();
        $invitation->expirationDatetime = new DateTimeImmutable('2026-06-22 10:00:00');

        self::assertSame($isExpired, $invitation->isExpired(new DateTimeImmutable($now)));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function momentsAroundTheExpiration(): iterable
    {
        yield 'a second before' => ['2026-06-22 09:59:59', false];
        yield 'exactly at' => ['2026-06-22 10:00:00', false];
        yield 'a second after' => ['2026-06-22 10:00:01', true];
    }
}
