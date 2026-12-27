<?php

declare(strict_types=1);

namespace App\Service\User;

use App\Entity\User;
use App\Enum\User\UserEmailType;
use App\Exception\User\EmailVerificationException;
use App\Repository\User\EmailVerificationCodeRepository;
use App\Service\Mail\User\EmailVerificationCodeEmail;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

readonly class EmailVerificationService
{
    public function __construct(
        private EntityManagerInterface          $entityManager,
        private EmailVerificationCodeRepository $repository,
        private EmailVerificationCodeEmail       $emailSender,
        private UserEmailLogService             $userEmailLogService,
        private EmailVerificationCodeGenerator   $codeGenerator,
        private PasswordHasherFactoryInterface   $passwordHasherFactory,
        private ClockInterface                  $clock,
    ) {
    }

    public function generateAndSend(User $user): void
    {
        $plainCode = $this->codeGenerator->generate($user);

        $this->emailSender->send($user->email, $user->username, $plainCode, $user->locale);
        $this->userEmailLogService->log($user, UserEmailType::EMAIL_VERIFICATION_OTP);
    }

    /**
     * @throws EmailVerificationException
     */
    public function verify(User $user, string $code): void
    {
        $verificationCode = $this->repository->findLatestUnusedForUser($user);

        if (!$verificationCode instanceof \App\Entity\User\EmailVerificationCode) {
            throw new EmailVerificationException('no_code_found');
        }

        $now = $this->clock->now();
        if ($verificationCode->isExpired($now)) {
            throw new EmailVerificationException('code_expired');
        }

        if ($verificationCode->hasReachedMaxAttempts()) {
            throw new EmailVerificationException('max_attempts_reached');
        }

        $hasher = $this->passwordHasherFactory->getPasswordHasher(User::class);
        if (!$hasher->verify($verificationCode->hashedCode, $code)) {
            $verificationCode->attempts++;
            $this->entityManager->flush();

            if ($verificationCode->hasReachedMaxAttempts()) {
                throw new EmailVerificationException('max_attempts_reached');
            }

            throw new EmailVerificationException('invalid_code');
        }

        $verificationCode->usedDatetime = $now;
        $user->confirmationDatetime = $now;
        $user->token = null;
        $this->entityManager->flush();
    }
}
