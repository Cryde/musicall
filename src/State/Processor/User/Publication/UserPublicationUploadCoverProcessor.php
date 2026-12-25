<?php declare(strict_types=1);

namespace App\State\Processor\User\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Publication\UserPublicationUploadCover;
use App\ApiResource\User\Publication\UserPublicationUploadCoverOutput;
use App\Entity\Image\PublicationCover;
use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Service\File\StoredFileReplacer;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Vich\UploaderBundle\Templating\Helper\UploaderHelper;

/**
 * @implements ProcessorInterface<UserPublicationUploadCover, UserPublicationUploadCoverOutput>
 */
readonly class UserPublicationUploadCoverProcessor implements ProcessorInterface
{
    public function __construct(
        private StoredFileReplacer $storedFileReplacer,
        private PublicationRepository $publicationRepository,
        private UploaderHelper $uploaderHelper,
        private CacheManager $cacheManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserPublicationUploadCoverOutput
    {
        /** @var UserPublicationUploadCover $data */
        /** @var Publication $publication */
        $publication = $this->publicationRepository->find($uriVariables['id']);

        $publicationCover = new PublicationCover();
        $publicationCover->setImageFile($data->imageFile);
        $publicationCover->publication = $publication;

        $this->storedFileReplacer->replace(
            ['publication' => $publication],
            $publication->cover,
            $publicationCover,
            'imageFile',
            static function (?PublicationCover $cover) use ($publication): void {
                $publication->cover = $cover;
            },
        );

        $path = $this->uploaderHelper->asset($publicationCover, 'imageFile');

        $response = new UserPublicationUploadCoverOutput();
        $response->uri = $path ? $this->cacheManager->getBrowserPath($path, 'publication_cover_300x300') : '';

        return $response;
    }
}
