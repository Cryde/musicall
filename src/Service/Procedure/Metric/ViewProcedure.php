<?php declare(strict_types=1);

namespace App\Service\Procedure\Metric;

use App\Contracts\Metric\ViewableInterface;
use App\Entity\User;
use App\Repository\Metric\ViewRepository;
use App\Service\Builder\Metric\ViewCacheDirector;
use App\Service\Builder\Metric\ViewDirector;
use App\Service\Identifier\RequestIdentifier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

class ViewProcedure
{
    final const DATE_VALIDITY_PERIOD = '24 hour ago';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ViewCacheDirector      $viewCacheDirector,
        private readonly ViewRepository         $viewRepository,
        private readonly RequestIdentifier      $requestIdentifier,
        private readonly ViewDirector           $viewDirector,
        private readonly ClockInterface         $clock,
    ) {
    }

    public function process(ViewableInterface $viewable, Request $request, ?User $user = null): void
    {
        $viewCache = $viewable->viewCache;
        if (!$viewCache instanceof \App\Entity\Metric\ViewCache) {
            $viewCache = $this->viewCacheDirector->build();
            $viewable->viewCache = $viewCache;
            $this->entityManager->persist($viewCache);
            $this->entityManager->flush();
        }

        $datetime = $this->clock->now()->modify(self::DATE_VALIDITY_PERIOD);

        if ($user instanceof \App\Entity\User) {
            $view = $this->viewRepository->findOneByUserAndPeriod($viewCache, $user, $datetime);
        } else {
            $view = $this->viewRepository->findOneByIdentifierAndPeriod($viewCache, $this->requestIdentifier->fromRequest($request), $datetime);
        }

        if (!$view instanceof \App\Entity\Metric\View) {
            $view = $this->viewDirector->build(
                $viewCache,
                $this->requestIdentifier->fromRequest($request),
                $user,
                $viewable->getViewableType(),
                $viewable->getViewableId(),
            );
            $this->entityManager->persist($view);
            $this->entityManager->refresh($viewCache);
            $viewCache->count += 1;
            $this->entityManager->flush();
        }
    }
}
