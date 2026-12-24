<?php declare(strict_types=1);

namespace App\State\Provider\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Publication;
use App\Entity\User;
use App\Exception\PublicationNotFoundException;
use App\Repository\PublicationRepository;
use App\Service\Builder\Publication\PublicationBuilder;
use App\Service\Metric\PublicationUserVoteResolver;
use App\Service\Procedure\Metric\ViewProcedure;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<\App\ApiResource\Publication\Publication>
 */
readonly class PublicationProvider implements ProviderInterface
{
    public function __construct(
        private PublicationRepository        $publicationRepository,
        private ViewProcedure                $viewProcedure,
        private RequestStack                 $requestStack,
        private Security                     $security,
        private PublicationBuilder           $publicationBuilder,
        private PublicationUserVoteResolver  $userVoteResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|null|object
    {
        $publication = $this->publicationRepository->findOneBy(['slug' => $uriVariables['slug']]);
        if (!$publication instanceof Publication) {
            throw new PublicationNotFoundException('publication.not_found');
        }

        // Check access for non-published publications
        if ($publication->status !== Publication::STATUS_ONLINE) {
            /** @var User|null $user */
            $user = $this->security->getUser();
            if (!$user || $publication->author->id !== $user->id) {
                throw new AccessDeniedHttpException('publication.access_denied');
            }
            // Never published: its author reads it at /user/publications/{id}/preview.
            if ($publication->thread === null || $publication->publicationDatetime === null) {
                throw new PublicationNotFoundException('publication.not_found');
            }
        }

        if ($publication->status === Publication::STATUS_ONLINE) {
            /** @var User $user */
            $user = $this->security->getUser();
            if (($request = $this->requestStack->getCurrentRequest()) instanceof Request) {
                $this->viewProcedure->process($publication, $request, $user);
            }
        }

        $userVotesByCacheId = $this->userVoteResolver->resolveForPublications([$publication]);
        $userVote = $publication->voteCache?->id !== null
            ? ($userVotesByCacheId[$publication->voteCache->id] ?? null)
            : null;

        return $this->publicationBuilder->buildItem($publication, $userVote);
    }
}
