<?php declare(strict_types=1);

namespace App\State\Provider\BandSpace\File;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFileActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Security\BandSpace\BandSpaceFilePublicShareChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * @implements ProviderInterface<StreamedResponse>
 */
readonly class BandSpaceFilePublicShareDownloadProvider implements ProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceFilePublicShareChecker $shareChecker,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private BandSpaceActivityRecorder $activityRecorder,
        private StorageInterface $vichStorage,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StreamedResponse
    {
        [$share, $version] = $this->shareChecker->checkOpen((string) $uriVariables['token']);
        $file = $share->bandSpaceFile;
        $request = $this->requestStack->getCurrentRequest();

        if ($share->passwordHash !== null) {
            // Read the password from a header, not the query string: query strings
            // leak into access logs, browser history and the Referer header.
            $submittedPassword = $request?->headers->get('X-Share-Password') ?? '';
            if ($submittedPassword === '') {
                throw new UnauthorizedHttpException('Bearer', 'band_space.file.share.password_required');
            }
            $hasher = $this->passwordHasherFactory->getPasswordHasher(User::class);
            if (!$hasher->verify($share->passwordHash, $submittedPassword)) {
                throw new UnauthorizedHttpException('Bearer', 'band_space.file.share.password_incorrect');
            }
        }

        $response = BandSpaceFileDownloadProvider::stream($file, $version, $this->vichStorage);
        // One ETag per link: another link's, or a member's, would pass for a resumption and leave this one at 0 access.
        $response->setEtag(hash('sha256', $share->id . $response->getEtag()));
        // A download cut and resumed is one access, however many requests it took (#1590).
        if ($request !== null && $response->isResumedBy($request)) {
            return $response;
        }

        $share->accessCount += 1;
        $share->lastAccessDatetime = new \DateTimeImmutable();

        $this->activityRecorder->record(
            $file->bandSpace,
            BandSpaceModule::File,
            BandSpaceFileActivityType::PublicAccessed,
            resourceId: (string) $file->id,
            actor: null,
            payload: ['share_id' => (string) $share->id],
        );

        $this->entityManager->flush();

        return $response;
    }
}
