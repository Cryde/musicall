<?php declare(strict_types=1);

namespace App\State\Processor\User\DeviceToken;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\DeviceToken\DeviceTokenResource;
use App\Entity\User;
use App\Enum\User\DevicePlatform;
use App\Repository\User\DeviceTokenRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Authenticator\Token\JWTPostAuthenticationToken;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * @implements ProcessorInterface<DeviceTokenResource, DeviceTokenResource>
 */
readonly class DeviceTokenRegisterProcessor implements ProcessorInterface
{
    public function __construct(
        private DeviceTokenRepository $deviceTokenRepository,
        private Security $security,
        private JWTTokenManagerInterface $jwtManager,
        #[Target('device_token_register')]
        private RateLimiterFactoryInterface $deviceTokenRegisterLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DeviceTokenResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        $this->refuseAnEndedSession($user);
        $this->deviceTokenRegisterLimiter->create($user->getUserIdentifier())->consume()->ensureAccepted();

        $this->deviceTokenRepository->register($user, $data->token, DevicePlatform::from($data->platform));

        return $data;
    }

    /**
     * An access token outlives its session by an hour at most, a push token has no end: registered during that hour, it
     * would bring the account's messages to that phone for good (#1578). A 401, so that a session still alive renews its
     * access token and registers with the new one.
     */
    private function refuseAnEndedSession(User $user): void
    {
        $accessToken = $this->security->getToken();
        if (!$user->sessionsEndedDatetime instanceof \DateTimeImmutable || !$accessToken instanceof JWTPostAuthenticationToken) {
            return;
        }

        if ($this->jwtManager->parse($accessToken->getCredentials())['iat'] < $user->sessionsEndedDatetime->getTimestamp()) {
            throw new UnauthorizedHttpException('Bearer', 'common.not_authenticated');
        }
    }
}
