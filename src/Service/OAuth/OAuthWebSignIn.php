<?php

declare(strict_types=1);

namespace App\Service\OAuth;

use App\Entity\User;
use App\Http\ReturnUrl;
use App\Mercure\MercureSubscriberCookie;
use App\Security\JwtCookieMinter;
use App\Security\SuspensionChecker;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * How a social sign-in on the site ends, whichever provider it went through (Google, Apple #1271):
 * a redirect back to the front end, carrying the session cookies or an error key the login page maps.
 */
readonly class OAuthWebSignIn
{
    /**
     * @param array{enabled: bool, same_site: ''|'lax'|'none'|'strict'|null, path: string, domain: ?string, secure: bool, http_only: bool, partitioned: bool, remove_token_from_body: bool} $refreshTokenCookie
     */
    public function __construct(
        private JWTTokenManagerInterface $jwtManager,
        private JwtCookieMinter $jwtCookieMinter,
        private RefreshTokenGeneratorInterface $refreshTokenGenerator,
        private RefreshTokenManagerInterface $refreshTokenManager,
        private MercureSubscriberCookie $mercureSubscriberCookie,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $frontendUrl,
        #[Autowire(param: 'gesdinet_jwt_refresh_token.ttl')]
        private int $refreshTokenTtl,
        #[Autowire(param: 'gesdinet_jwt_refresh_token.token_parameter_name')]
        private string $refreshTokenCookieName,
        #[Autowire(param: 'gesdinet_jwt_refresh_token.cookie')]
        private array $refreshTokenCookie,
        private ReturnUrl $returnUrlCheck,
        private ClockInterface $clock,
    ) {
    }

    public function isSafeReturnUrl(string $url): bool
    {
        return $this->returnUrlCheck->isSafe($url, $this->frontendUrl);
    }

    /** Where to land after signing in: the page the visitor came from when it is safe, the home page otherwise. */
    public function redirectUrlFor(?string $returnUrl): string
    {
        if ($returnUrl === null || $returnUrl === '' || !$this->isSafeReturnUrl($returnUrl)) {
            return $this->frontendUrl;
        }

        return str_starts_with($returnUrl, '/') ? $this->frontendUrl . $returnUrl : $returnUrl;
    }

    /**
     * Signs the user in. The cookies are minted here rather than by a firewall, so no user checker
     * runs: a suspended account is refused explicitly instead.
     */
    public function complete(User $user, string $redirectUrl, Request $request): RedirectResponse
    {
        if ($user->isSuspended()) {
            return $this->fail(SuspensionChecker::MESSAGE_KEY);
        }

        $response = new RedirectResponse($redirectUrl);
        $this->jwtCookieMinter->attachTo($response, $this->jwtManager->create($user));

        $refreshToken = $this->refreshTokenGenerator->createForUserWithTtl($user, $this->refreshTokenTtl);
        // Read before saving, as gesdinet does: a hashing manager leaves only the hash on the model
        $refreshTokenString = $refreshToken->getRefreshToken();
        $this->refreshTokenManager->save($refreshToken);
        // The cookie gesdinet sets on a password login, built from the same configuration
        $response->headers->setCookie(new Cookie(
            $this->refreshTokenCookieName,
            $refreshTokenString,
            $refreshToken->getValid()?->getTimestamp() ?? $this->clock->now()->getTimestamp() + $this->refreshTokenTtl,
            $this->refreshTokenCookie['path'],
            $this->refreshTokenCookie['domain'],
            $this->refreshTokenCookie['secure'],
            $this->refreshTokenCookie['http_only'],
            false,
            $this->refreshTokenCookie['same_site'],
            $this->refreshTokenCookie['partitioned'],
        ));

        // This path mints its own cookies and never reaches Lexik's success handler, so the listener
        // that renews the Mercure subscriber cookie on login and on refresh does not fire here.
        // Without this call a social sign-in would have no subscriber token until the first refresh,
        // an hour later.
        $this->mercureSubscriberCookie->attachTo($response, $user, $request);

        return $response;
    }

    /** Back to the login page with the error key, still on the way back to the page the visitor started from. */
    public function fail(string $error, ?string $returnUrl = null): RedirectResponse
    {
        $query = ['oauth_error' => $error];
        if ($returnUrl !== null && $this->returnUrlCheck->isSafePath($returnUrl)) {
            $query['return_url'] = $returnUrl;
        }

        return new RedirectResponse($this->frontendUrl . '/login?' . http_build_query($query));
    }
}
