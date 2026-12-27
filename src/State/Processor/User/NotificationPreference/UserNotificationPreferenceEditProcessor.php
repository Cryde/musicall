<?php

declare(strict_types=1);

namespace App\State\Processor\User\NotificationPreference;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\NotificationPreference\UserNotificationPreferenceEdit;
use App\Entity\User;
use App\Entity\User\UserNotificationPreference;
use App\Service\Builder\User\NotificationPreference\UserNotificationPreferenceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<UserNotificationPreferenceEdit, UserNotificationPreferenceEdit>
 */
readonly class UserNotificationPreferenceEditProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private EntityManagerInterface $entityManager,
        private UserNotificationPreferenceMapper $preferenceMapper,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserNotificationPreferenceEdit
    {
        /** @var UserNotificationPreferenceEdit $data */
        /** @var User $user */
        $user = $this->security->getUser();
        $preference = $user->notificationPreference;

        if (!$preference) {
            $preference = new UserNotificationPreference();
            $preference->user = $user;
            $user->notificationPreference = $preference;
            $this->entityManager->persist($preference);
        }

        $this->preferenceMapper->apply($data, $preference);
        $preference->updateDatetime = $this->clock->now();

        $this->entityManager->flush();

        return $this->preferenceMapper->toResource($preference);
    }
}
