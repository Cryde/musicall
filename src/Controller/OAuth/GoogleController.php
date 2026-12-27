<?php

declare(strict_types=1);

namespace App\Controller\OAuth;

use App\Locale\RequestLocaleResolver;
use App\Service\OAuth\Google\GoogleUserDataMapper;
use App\Service\OAuth\OAuthUserData;
use App\Service\OAuth\OAuthUserService;
use App\Service\OAuth\OAuthWebSignIn;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use League\OAuth2\Client\Provider\GoogleUser;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class GoogleController extends AbstractOAuthController
{
    public function __construct(
        ClientRegistry $clientRegistry,
        OAuthUserService $oAuthUserService,
        OAuthWebSignIn $webSignIn,
        LoggerInterface $logger,
        RequestLocaleResolver $requestLocaleResolver,
        private readonly GoogleUserDataMapper $userDataMapper,
    ) {
        parent::__construct($clientRegistry, $oAuthUserService, $webSignIn, $logger, $requestLocaleResolver);
    }

    protected function getProviderName(): string
    {
        return 'google';
    }

    protected function getClientName(): string
    {
        return 'google';
    }

    protected function getScopes(): array
    {
        return ['email', 'profile'];
    }

    protected function extractUserData(object $resourceOwner): OAuthUserData
    {
        /** @var GoogleUser $resourceOwner */
        return $this->userDataMapper->fromClaims($resourceOwner->toArray());
    }

    #[Route('/oauth/google', name: 'oauth_google_start', options: ['expose' => true])]
    public function start(Request $request): RedirectResponse
    {
        return $this->connect($request);
    }

    #[Route('/oauth/google/callback', name: 'oauth_google_callback')]
    public function callbackAction(Request $request): RedirectResponse
    {
        return $this->callback($request);
    }
}
