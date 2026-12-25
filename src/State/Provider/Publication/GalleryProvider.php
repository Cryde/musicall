<?php declare(strict_types=1);

namespace App\State\Provider\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Gallery;
use App\Entity\User;
use App\Exception\PublicationNotFoundException;
use App\Repository\GalleryRepository;
use App\Service\Builder\Publication\GalleryBuilder;
use App\Service\Procedure\Metric\ViewProcedure;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<\App\ApiResource\Publication\Gallery>
 */
readonly class GalleryProvider implements ProviderInterface
{
    public function __construct(
        private GalleryRepository  $galleryRepository,
        private ViewProcedure      $viewProcedure,
        private RequestStack       $requestStack,
        private Security           $security,
        private GalleryBuilder $galleryBuilder,
    ) {
    }

    /**
     * @throws PublicationNotFoundException
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|null|object
    {
        // One that is not online is read by its author at /user/galleries/{id}/preview.
        $gallery = $this->galleryRepository->findOneBy(['slug' => $uriVariables['slug'], 'status' => Gallery::STATUS_ONLINE]);
        if (!$gallery instanceof Gallery) {
            throw new PublicationNotFoundException('publication.gallery.not_found');
        }

        /** @var User $user */
        $user = $this->security->getUser();
        if (($request = $this->requestStack->getCurrentRequest()) instanceof Request) {
            $this->viewProcedure->process($gallery, $request, $user);
        }

        return $this->galleryBuilder->buildFromEntity($gallery);
    }
}
