<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Invitation\BandSpaceInvitationCreate;
use App\ApiResource\BandSpace\Invitation\BandSpaceInvitationResource;
use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceSettingsActivityType;
use App\Event\BandSpaceInvitationSentEvent;
use App\Repository\BandSpace\BandSpaceInvitationRepository;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\UserRepository;
use App\Security\BandSpace\BandSpaceAdminChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\Builder\BandSpace\BandSpaceInvitationBuilder;
use App\Service\Mail\BandSpace\BandSpaceInvitationExistingUserEmail;
use App\Service\Mail\BandSpace\BandSpaceInvitationNewUserEmail;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<BandSpaceInvitationCreate, BandSpaceInvitationResource>
 */
readonly class BandSpaceInvitationCreateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceAdminChecker $adminChecker,
        private BandSpaceMembershipRepository $bandSpaceMembershipRepository,
        private BandSpaceInvitationRepository $bandSpaceInvitationRepository,
        private UserRepository $userRepository,
        private BandSpaceInvitationBuilder $bandSpaceInvitationBuilder,
        private BandSpaceInvitationExistingUserEmail $existingUserEmail,
        private BandSpaceInvitationNewUserEmail $newUserEmail,
        private RouterInterface $router,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private Security $security,
        #[Target('band_space_invitation')]
        private RateLimiterFactoryInterface $bandSpaceInvitationLimiter,
        private EventDispatcherInterface $eventDispatcher,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @param BandSpaceInvitationCreate $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BandSpaceInvitationResource
    {
        /** @var User $currentUser */
        $currentUser = $this->security->getUser();

        $this->bandSpaceInvitationLimiter->create($currentUser->getUserIdentifier())->consume()->ensureAccepted();

        $identifier = trim($data->identifier);

        [$bandSpace] = $this->adminChecker->checkAdminForWrite((string) $uriVariables['bandSpaceId'], $currentUser);

        $isEmail = str_contains($identifier, '@');

        if ($isEmail) {
            $email = mb_strtolower($identifier);
            $existingUser = $this->userRepository->findOneBy(['email' => $email]);
        } else {
            // Username existence is guaranteed by InvitationIdentifierValidator
            $existingUser = $this->userRepository->findOneBy(['username' => $identifier]);
            \assert($existingUser !== null);
            $email = mb_strtolower($existingUser->email);
        }

        if ($existingUser && $this->bandSpaceMembershipRepository->isMember($bandSpace, $existingUser)) {
            throw new ConflictHttpException('band_space.invitation.user_already_member');
        }

        $pendingInvitation = $this->bandSpaceInvitationRepository->findPendingByEmailAndBandSpace($email, $bandSpace);
        if ($pendingInvitation instanceof BandSpaceInvitation) {
            throw new ConflictHttpException('band_space.invitation.already_pending');
        }

        $invitation = new BandSpaceInvitation();
        $invitation->bandSpace = $bandSpace;
        $invitation->invitedBy = $currentUser;
        $invitation->email = $email;
        $invitation->token = bin2hex(random_bytes(32));
        $invitation->existingUser = $existingUser;
        $invitation->invitedByUsername = !$isEmail;

        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $this->bandSpaceActivityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Settings,
            type: BandSpaceSettingsActivityType::InvitationSent,
            resourceId: $invitation->id,
            actor: $currentUser,
            payload: $invitation->inviteeActivityPayload(),
        );
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new BandSpaceInvitationSentEvent($invitation));

        $baseUrl = $this->router->generate('app_homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        if ($existingUser instanceof User) {
            $this->existingUserEmail->send(
                $email,
                $existingUser->username,
                $currentUser->username,
                $bandSpace->name,
                $baseUrl . 'band/invitation/' . $invitation->token,
                $existingUser->locale,
            );
        } else {
            $this->newUserEmail->send(
                $email,
                $currentUser->username,
                $bandSpace->name,
                $baseUrl . 'register?invitation_token=' . $invitation->token,
                // No account to read a locale from: the one this request resolved (RequestLocaleListener).
                $this->localeSwitcher->getLocale(),
            );
        }

        return $this->bandSpaceInvitationBuilder->buildItem($invitation);
    }
}
