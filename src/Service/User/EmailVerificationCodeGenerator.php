<?php

declare(strict_types=1);

namespace App\Service\User;

use App\Entity\User;
use App\Entity\User\EmailVerificationCode;
use App\Exception\User\EmailVerificationException;
use App\Repository\User\EmailVerificationCodeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

readonly class EmailVerificationCodeGenerator
{
    private const int CODE_LENGTH = 6;
    /** How long a code works, which its emails say too. */
    public const int EXPIRY_MINUTES = 15;
    private const int COOLDOWN_SECONDS = 60;

    public function __construct(
        private EntityManagerInterface          $entityManager,
        private EmailVerificationCodeRepository $repository,
        private PasswordHasherFactoryInterface   $passwordHasherFactory,
        private ClockInterface                  $clock,
    ) {
    }

    /**
     * Creates a verification code for the user and returns the plain code.
     *
     * @throws EmailVerificationException if cooldown is not expired
     */
    public function generate(User $user): string
    {
        $now = $this->clock->now();
        $latestCode = $this->repository->findLatestUnusedForUser($user);
        if ($latestCode instanceof \App\Entity\User\EmailVerificationCode && !$this->isCooldownExpired($latestCode, $now)) {
            throw new EmailVerificationException('cooldown_not_expired');
        }

        $this->repository->invalidateAllForUser($user);

        $plainCode = str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);

        $verificationCode = new EmailVerificationCode();
        $verificationCode->user = $user;
        $hasher = $this->passwordHasherFactory->getPasswordHasher(User::class);
        $verificationCode->hashedCode = $hasher->hash($plainCode);
        $verificationCode->expirationDatetime = $verificationCode->creationDatetime->modify(sprintf('+%d minutes', self::EXPIRY_MINUTES));

        $this->entityManager->persist($verificationCode);
        $this->entityManager->flush();

        return $plainCode;
    }

    private function isCooldownExpired(EmailVerificationCode $code, \DateTimeImmutable $now): bool
    {
        $cooldownEnd = $code->creationDatetime->modify(sprintf('+%d seconds', self::COOLDOWN_SECONDS));

        return $cooldownEnd < $now;
    }
}
