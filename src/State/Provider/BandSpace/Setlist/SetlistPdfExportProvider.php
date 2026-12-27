<?php declare(strict_types=1);

namespace App\State\Provider\BandSpace\Setlist;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\BandSpace\Setlist;
use App\Entity\User;
use App\Http\ContentDisposition;
use App\Repository\BandSpace\SetlistRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\Setlist\SetlistPdfOptionsBuilder;
use App\Service\Setlist\SetlistPdfRenderer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * @implements ProviderInterface<Response>
 */
readonly class SetlistPdfExportProvider implements ProviderInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private SetlistRepository $setlistRepository,
        private SetlistPdfRenderer $pdfRenderer,
        private SetlistPdfOptionsBuilder $optionsBuilder,
        private Security $security,
        private RequestStack $requestStack,
        #[Target('setlist_pdf')]
        private RateLimiterFactoryInterface $pdfLimiter,
        private ContentDisposition $contentDisposition,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMember((string) $uriVariables['bandSpaceId'], $user);

        // Archived setlists are intentionally still exportable, matching the
        // policy of GET /setlists/{id} (archived setlists stay readable for
        // restore/audit flows).
        $setlist = $this->setlistRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$setlist instanceof Setlist) {
            throw new NotFoundHttpException('band_space.setlist.not_found');
        }

        // Charged once the export is known to be real: an outsider or a wrong id spends nothing.
        $this->pdfLimiter->create($user->id)->consume()->ensureAccepted();

        $options = $this->optionsBuilder->fromRequest($this->requestStack->getCurrentRequest());
        $stats = $this->setlistRepository->durationStats($setlist);

        $pdfBinary = $this->pdfRenderer->render($setlist, $options, $stats['total'], $stats['missing']);

        $response = new Response($pdfBinary);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', $this->contentDisposition->attachment($setlist->name . '.pdf'));

        return $response;
    }
}
