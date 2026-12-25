<?php declare(strict_types=1);

namespace App\State\Processor\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\ChangePassword;
use App\Entity\User;
use App\Security\Observability\AuthContextBuilder;
use App\Service\User\AccountSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * @implements ProcessorInterface<ChangePassword, void>
 */
class ChangePasswordProcessor implements ProcessorInterface
{
    public function __construct(
        readonly private Security                    $security,
        readonly private UserPasswordHasherInterface $userPasswordHasher,
        readonly private EntityManagerInterface      $entityManager,
        readonly private AccountSessions             $accountSessions,
        readonly private RequestStack                $requestStack,
        readonly private AuthContextBuilder          $authContextBuilder,
    ) {
    }

    /**
     * @param ChangePassword $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $user->password = $this->userPasswordHasher->hashPassword($user, $data->getNewPassword());
        // The app builds that send no refresh token here lose this session too, and sign in again within the hour.
        $request = $this->requestStack->getCurrentRequest();
        $currentRefreshToken = $request === null ? null : $this->authContextBuilder->presentedRefreshToken($request);
        // One transaction, so the new password and the end of the other sessions go together (#1578).
        $this->entityManager->wrapInTransaction(fn() => $this->accountSessions->endAllBut($user, $currentRefreshToken));
    }
}
