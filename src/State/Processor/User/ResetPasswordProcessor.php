<?php declare(strict_types=1);

namespace App\State\Processor\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\ResetPassword;
use App\Exception\User\ResetPasswordInvalidTokenException;
use App\Repository\UserRepository;
use App\Service\User\AccountSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * @implements ProcessorInterface<ResetPassword, void>
 */
readonly class ResetPasswordProcessor implements ProcessorInterface
{
    public function __construct(
        private UserRepository              $userRepository,
        private UserPasswordHasherInterface $userPasswordHasher,
        private EntityManagerInterface      $entityManager,
        private AccountSessions             $accountSessions,
    ) {
    }

    /**
     * @throws ResetPasswordInvalidTokenException
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        if (!($user = $this->userRepository->findByTokenAndLimitDatetime($uriVariables['token'])) instanceof \App\Entity\User) {
            throw new ResetPasswordInvalidTokenException('user.reset_password.token_invalid');
        }
        $user->password = $this->userPasswordHasher->hashPassword($user, $data->password);
        // One transaction, so the new password and the end of the sessions opened with the old one go together (#1578).
        $this->entityManager->wrapInTransaction(fn() => $this->accountSessions->endAll($user));
    }
}
