<?php

declare(strict_types=1);

namespace App\Service\OAuth;

use App\Entity\SocialAccount;
use App\Entity\User;
use App\Entity\User\UserProfile;
use App\Enum\User\ClientPlatform;
use App\Enum\User\RegistrationMethod;
use App\Event\UserConfirmedEvent;
use App\Exception\OAuth\OAuthEmailExistsException;
use App\Exception\OAuth\OAuthEmailNotVerifiedException;
use App\Locale\RequestLocaleResolver;
use App\Repository\RefreshTokenRepository;
use App\Repository\SocialAccountRepository;
use App\Repository\UserRepository;
use App\Service\BandSpace\BandSpaceChangeSignal;
use App\Service\Procedure\BandSpace\AcceptPendingInvitationsProcedure;
use App\Service\User\RegistrationCampaign;
use App\Service\User\RegistrationOriginRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use function Symfony\Component\String\u;

readonly class OAuthUserService
{
    public function __construct(
        private EntityManagerInterface            $entityManager,
        private UserRepository                    $userRepository,
        private SocialAccountRepository           $socialAccountRepository,
        private ProfilePictureImporter            $profilePictureImporter,
        private EventDispatcherInterface          $eventDispatcher,
        private RequestStack                      $requestStack,
        private RequestLocaleResolver             $requestLocaleResolver,
        private AcceptPendingInvitationsProcedure $acceptPendingInvitationsProcedure,
        private BandSpaceChangeSignal             $bandSpaceChangeSignal,
        private RegistrationOriginRecorder        $registrationOriginRecorder,
        private RefreshTokenRepository            $refreshTokenRepository,
    ) {
    }

    /**
     * @param ClientPlatform $platformWithoutHeader what a new account is recorded as when the client did not name itself
     * @param RegistrationCampaign|null $campaign the campaign of the visit, recorded only if the account is created here
     * @param string|null $pageLocale the enabled locale of the page a web sign-in started from (#1371): its callback
     *                                carries no X-Locale, and Apple's cross-site POST not even the locale cookie
     *
     * @throws OAuthEmailExistsException
     * @throws OAuthEmailNotVerifiedException
     */
    public function findOrCreateUser(OAuthUserData $userData, string $provider, ?User $currentUser = null, ClientPlatform $platformWithoutHeader = ClientPlatform::Web, ?RegistrationCampaign $campaign = null, ?string $pageLocale = null): OAuthResult
    {
        // Check if social account already exists
        $socialAccount = $this->socialAccountRepository->findByProviderAndProviderId($provider, $userData->id);

        if ($socialAccount instanceof \App\Entity\SocialAccount) {
            // User already linked this social account - this is a login
            $user = $socialAccount->user;
            $user->lastLoginDatetime = new \DateTime();
            $this->entityManager->flush();

            return new OAuthResult($user, false);
        }

        // If user is logged in, link the social account to their existing account
        if ($currentUser instanceof \App\Entity\User) {
            $this->createSocialAccount($currentUser, $provider, $userData->id, $userData->email);

            return new OAuthResult($currentUser, false);
        }

        // Refuse to create an account from an email the provider has not verified.
        // An unverified email is untrusted, so reject before it is even used to look
        // up or create a user (SECURITY-FIX.md finding 14). Existing logins and links
        // above are unaffected - they return before this point.
        if (!$userData->emailVerified) {
            throw new OAuthEmailNotVerifiedException();
        }

        // Check if email already exists (email conflict)
        $existingUser = $this->userRepository->findOneBy(['email' => $userData->email]);

        if ($existingUser !== null) {
            throw new OAuthEmailExistsException();
        }

        $user = $this->buildUser($userData->email, $userData->username, $userData->displayName, RegistrationMethod::from($provider), $platformWithoutHeader, $campaign, $pageLocale);
        // One transaction: an account saved without its social link has no password either, so nothing could sign in to
        // it, and its email would be refused at the next try (#1578).
        $this->entityManager->wrapInTransaction(function () use ($user, $provider, $userData): void {
            // A new account has no session: one left under its username is a previous owner's.
            $this->refreshTokenRepository->deleteForUsername($user->username);
            $this->entityManager->persist($user);
            $this->createSocialAccount($user, $provider, $userData->id, $userData->email);
        });

        // Import profile picture from OAuth provider
        if ($userData->pictureUrl !== null) {
            $this->profilePictureImporter->importFromUrl($user, $userData->pictureUrl);
            $this->entityManager->flush();
        }

        // Not on an event: UserRegisteredEvent would mail a code to an already verified email, and a
        // UserConfirmedEvent listener would run it twice here. The password path calls it at confirmation.
        $this->acceptPendingInvitationsProcedure->process($user);
        // Now, not at terminate: the web callbacks answer a redirect, which the signal treats as a failure.
        $this->bandSpaceChangeSignal->publish();
        $this->eventDispatcher->dispatch(new UserConfirmedEvent($user));

        return new OAuthResult($user, true);
    }

    private function buildUser(string $email, string $username, ?string $displayName, RegistrationMethod $method, ClientPlatform $platformWithoutHeader, ?RegistrationCampaign $campaign, ?string $pageLocale): User
    {
        // Ensure username is unique
        $baseUsername = $this->sanitizeUsername($username);
        $finalUsername = $this->ensureUniqueUsername($baseUsername);

        $user = new User();
        $user->email = $email;
        $user->username = $finalUsername;
        $user->password = null; // Social-only user, no password
        $user->confirmationDatetime = new \DateTime(); // Auto-confirmed
        $user->lastLoginDatetime = new \DateTime(); // First login
        $this->registrationOriginRecorder->record($user, $method, $pageLocale ?? $this->requestLocale($user), $platformWithoutHeader, $campaign);

        $profile = new UserProfile();
        $profile->displayName = $displayName;
        $user->profile = $profile;

        return $user;
    }

    /**
     * Resolved here, not read from the LocaleSwitcher: the app's Google sign-in creates the user inside the firewall,
     * before RequestLocaleListener has run. Nobody is signed in yet, hence no user. No request at all keeps the default.
     */
    private function requestLocale(User $newUser): string
    {
        $request = $this->requestStack->getCurrentRequest();

        return $request !== null ? $this->requestLocaleResolver->resolve($request, null) : $newUser->locale;
    }

    private function createSocialAccount(User $user, string $provider, string $providerId, string $email): SocialAccount
    {
        $socialAccount = new SocialAccount();
        $socialAccount->user = $user;
        $socialAccount->provider = $provider;
        $socialAccount->providerId = $providerId;
        $socialAccount->email = $email;

        $this->entityManager->persist($socialAccount);
        $this->entityManager->flush();

        return $socialAccount;
    }

    private function sanitizeUsername(string $username): string
    {
        $sanitized = u($username)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9_]/', '')
            ->truncate(50)
            ->toString();

        return $sanitized ?: 'user';
    }

    private function ensureUniqueUsername(string $baseUsername): string
    {
        $username = $baseUsername;
        $counter = 1;

        while ($this->userRepository->findOneBy(['username' => $username]) !== null) {
            $username = $baseUsername . $counter;
            $counter++;
        }

        return $username;
    }
}
