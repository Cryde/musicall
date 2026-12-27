<?php declare(strict_types=1);

namespace App\Security\BandSpace;

use App\Entity\BandSpace\BandSpaceFileShare;
use App\Entity\BandSpace\BandSpaceFileVersion;
use App\Repository\BandSpace\BandSpaceFileShareRepository;
use App\Service\BandSpace\ShareTokenService;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * What stands in front of a public file link, for its metadata and for its download (#1577): the visitor's
 * request budget, which both share, then the link, its file and its space.
 */
readonly class BandSpaceFilePublicShareChecker
{
    public function __construct(
        private BandSpaceFileShareRepository $shareRepository,
        private ShareTokenService $tokenService,
        private RequestStack $requestStack,
        #[Target('band_space_file_share_access')]
        private RateLimiterFactoryInterface $shareAccessLimiter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{0: BandSpaceFileShare, 1: BandSpaceFileVersion} the share and the version it serves
     */
    public function checkOpen(string $token): array
    {
        $clientIp = $this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown';
        $this->shareAccessLimiter->create($clientIp)->consume()->ensureAccepted();

        $share = $this->shareRepository->findOneByTokenHash($this->tokenService->hashOf($token));
        if (!$share instanceof BandSpaceFileShare) {
            throw new NotFoundHttpException('band_space.file.share.not_found');
        }

        if ($share->isRevoked()) {
            throw new GoneHttpException('band_space.file.share.revoked');
        }

        if ($share->isExpired($this->clock->now())) {
            throw new GoneHttpException('band_space.file.share.expired');
        }

        $file = $share->bandSpaceFile;
        // Pending deletion is a 404, not the 410 of a link that is over: restoring the space opens it again.
        if ($file->isArchived() || $file->bandSpace->isPendingDeletion()) {
            throw new NotFoundHttpException('band_space.file.not_found');
        }

        if (!$file->currentVersion instanceof BandSpaceFileVersion) {
            throw new NotFoundHttpException('band_space.file.no_version');
        }

        return [$share, $file->currentVersion];
    }
}
