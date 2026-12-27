<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\User;
use App\Repository\BandSpace\BandSpaceInvitationRepository;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceInvitationFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** An invitation is no longer pending at the exact second it expires, in every query. */
#[ResetDatabase]
class BandSpaceInvitationRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';

    /** The email each invitation is sent to, with its expiration around NOW. */
    private const array EXPIRATIONS = [
        'a-second-ago@example.com' => '2026-06-15 09:59:59',
        'right-now@example.com' => '2026-06-15 10:00:00',
        'in-a-second@example.com' => '2026-06-15 10:00:01',
    ];

    private BandSpace $bandSpace;

    private User $invitee;

    protected function setUp(): void
    {
        self::mockTime(self::NOW);
        $this->bandSpace = BandSpaceFactory::new()->create();
        $this->invitee = UserFactory::new()->asBaseUser()->create();
        foreach (self::EXPIRATIONS as $email => $expiration) {
            BandSpaceInvitationFactory::new()->create([
                'bandSpace' => $this->bandSpace,
                'email' => $email,
                'existingUser' => $this->invitee,
                'token' => $email,
                'expirationDatetime' => new DateTimeImmutable($expiration),
            ]);
        }
    }

    public function test_the_pending_invitations_of_a_band_space(): void
    {
        $this->assertSame(['in-a-second@example.com'], $this->emailsOf($this->repository()->findPendingByBandSpace($this->bandSpace)));
    }

    public function test_a_pending_invitation_by_token(): void
    {
        $this->assertSame(
            ['in-a-second@example.com'],
            $this->emailsFoundBy(fn (string $email): ?BandSpaceInvitation => $this->repository()->findPendingByToken($email)),
        );
    }

    public function test_a_pending_invitation_by_email_and_band_space(): void
    {
        $this->assertSame(
            ['in-a-second@example.com'],
            $this->emailsFoundBy(fn (string $email): ?BandSpaceInvitation => $this->repository()->findPendingByEmailAndBandSpace($email, $this->bandSpace)),
        );
    }

    public function test_the_pending_invitations_by_email(): void
    {
        $this->assertSame(
            ['in-a-second@example.com'],
            $this->emailsFoundBy(fn (string $email): ?BandSpaceInvitation => $this->repository()->findPendingByEmail($email)[0] ?? null),
        );
    }

    public function test_the_invitations_a_user_can_accept(): void
    {
        $this->assertSame(['in-a-second@example.com'], $this->emailsOf($this->repository()->findAcceptableBy($this->invitee)));
    }

    public function test_the_expired_invitations_still_marked_pending(): void
    {
        $this->assertSame(['a-second-ago@example.com', 'right-now@example.com'], $this->emailsOf($this->repository()->findExpiredPending()));
    }

    /**
     * @param \Closure(string): ?BandSpaceInvitation $find
     *
     * @return list<string>
     */
    private function emailsFoundBy(\Closure $find): array
    {
        return $this->emailsOf(array_filter(array_map($find, array_keys(self::EXPIRATIONS))));
    }

    /**
     * @param array<BandSpaceInvitation> $invitations
     *
     * @return list<string>
     */
    private function emailsOf(array $invitations): array
    {
        $emails = array_map(static fn (BandSpaceInvitation $invitation): string => $invitation->email, array_values($invitations));
        sort($emails);

        return $emails;
    }

    private function repository(): BandSpaceInvitationRepository
    {
        return self::getContainer()->get(BandSpaceInvitationRepository::class);
    }
}
