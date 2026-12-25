<?php

declare(strict_types=1);

namespace App\State\Provider\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\User\UsernameAvailability;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\User\DisplayNameRules;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<UsernameAvailability>
 */
readonly class UsernameAvailabilityProvider implements ProviderInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UsernameAvailability
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $username = $uriVariables['username'];

        $dto = new UsernameAvailability();
        $dto->username = $username;
        // As a rename answers, its length and characters aside: a member may change the case of their own username,
        // not ask for the same one.
        $dto->available = $username !== $user->username
            && !DisplayNameRules::isReserved($username)
            && !$this->userRepository->isUsernameOfAnotherUser($username, $user);

        return $dto;
    }
}
