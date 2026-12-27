<?php declare(strict_types=1);

namespace App\State\Processor\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\ApiResource\User\Register;
use App\Entity\User;
use App\Entity\User\UserNotificationPreference;
use App\Entity\User\UserProfile;
use App\Enum\User\RegistrationMethod;
use App\Event\UserRegisteredEvent;
use App\Exception\User\UserAlreadyLoggedException;
use App\Http\QueuedCookies;
use App\Http\RateLimitedAccess;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Service\User\RegistrationCampaign;
use App\Service\User\RegistrationOriginRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<Register, void>
 */
readonly class RegisterProcessor implements ProcessorInterface
{
    /** The email switches of the web sign-up box (#1445), named alike on Register and on the preference. */
    private const array EMAIL_SWITCHES = [
        'marketing',
        'siteNews',
        'activityReminder',
        'weeklyRecap',
        'messageReceived',
        'publicationComment',
        'forumReply',
        'bandAgendaReminder',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $userPasswordHasher,
        private Security $security,
        private EventDispatcherInterface $eventDispatcher,
        #[Target('registration')]
        private RateLimiterFactoryInterface $registrationLimiter,
        #[Target('registration_attempt')]
        private RateLimiterFactoryInterface $registrationAttemptLimiter,
        private ValidatorInterface $validator,
        private RequestStack $requestStack,
        private LocaleSwitcher $localeSwitcher,
        private RegistrationOriginRecorder $registrationOriginRecorder,
        private EmailConfirmationCookie $emailConfirmationCookie,
        private RateLimitedAccess $rateLimitedAccess,
        private QueuedCookies $queuedCookies,
    ) {
    }

    /**
     * @param Register $data
     *
     * @throws UserAlreadyLoggedException
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        if ($this->security->getUser() instanceof \Symfony\Component\Security\Core\User\UserInterface) {
            throw new UserAlreadyLoggedException('user.register.already_logged_in');
        }

        $request = $this->requestStack->getCurrentRequest();
        $ip = $request?->getClientIp() ?? 'unknown';
        // Every attempt, valid or not, before validation can answer whether an email is taken.
        $this->rateLimitedAccess->consume($this->registrationAttemptLimiter, $ip);
        $this->validator->validate($data, $operation->getValidationContext() ?? []);
        $this->rateLimitedAccess->consume($this->registrationLimiter, $ip);

        $user = new User();
        $user->username = $data->username;
        $user->email = $data->email;
        $user->plainPassword = $data->password;
        $campaign = RegistrationCampaign::fromFields([
            'utm_source' => $data->utmSource,
            'utm_medium' => $data->utmMedium,
            'utm_campaign' => $data->utmCampaign,
            'referrer_host' => $data->referrerHost,
        ]);
        // The language they signed up in, so their emails follow it from the verification code on.
        $this->registrationOriginRecorder->record($user, RegistrationMethod::Password, $this->localeSwitcher->getLocale(), campaign: $campaign);

        $user->password = $this->userPasswordHasher->hashPassword(
            $user,
            $data->password
        );

        $profile = new UserProfile();
        $user->profile = $profile;
        $user->notificationPreference = $this->chosenEmailPreference($data);

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new UserRegisteredEvent($user));
        if ($request instanceof Request) {
            $this->queuedCookies->queue($request, $this->emailConfirmationCookie->createFor($user));
        }
    }

    /** Null when no email was chosen: without a row the defaults apply. */
    private function chosenEmailPreference(Register $data): ?UserNotificationPreference
    {
        $preference = null;
        foreach (self::EMAIL_SWITCHES as $switch) {
            if ($data->{$switch} !== null) {
                $preference ??= new UserNotificationPreference();
                $preference->{$switch} = $data->{$switch};
            }
        }

        return $preference;
    }
}
