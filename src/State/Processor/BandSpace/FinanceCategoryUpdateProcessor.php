<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Finance\FinanceCategoryResource;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFinanceActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\FinanceCategoryRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\BandSpaceChangeSignal;
use App\Service\Builder\BandSpace\FinanceCategoryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<FinanceCategoryResource, FinanceCategoryResource>
 */
readonly class FinanceCategoryUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private FinanceCategoryRepository $financeCategoryRepository,
        private FinanceEntryRepository $financeEntryRepository,
        private FinanceCategoryBuilder $financeCategoryBuilder,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private Security $security,
        private RequestStack $requestStack,
        private BandSpaceChangeSignal $changeSignal,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param FinanceCategoryResource $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FinanceCategoryResource
    {
        /** @var User $user */
        $user = $this->security->getUser();

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $category = $this->financeCategoryRepository->findOneByIdAndBandSpace($data->id, $bandSpace);
        if (!$category instanceof \App\Entity\BandSpace\FinanceCategory) {
            throw new NotFoundHttpException('band_space.finance.category.not_found');
        }

        $requestPayload = $this->requestStack->getCurrentRequest()?->toArray() ?? [];

        $oldName = $category->name;

        if (array_key_exists('name', $requestPayload)) {
            $category->name = $data->name;
        }

        if (array_key_exists('position', $requestPayload)) {
            $category->position = $data->position;
        }

        if (array_key_exists('parent_id', $requestPayload)) {
            if ($data->parentId === null) {
                $category->parent = null;
            } else {
                $parent = $this->financeCategoryRepository->findOneByIdAndBandSpace($data->parentId, $bandSpace);
                if (!$parent instanceof \App\Entity\BandSpace\FinanceCategory) {
                    throw new NotFoundHttpException('band_space.finance.category.parent_not_found');
                }
                if ($parent->parent instanceof \App\Entity\BandSpace\FinanceCategory) {
                    throw new BadRequestHttpException('band_space.finance.category.move_max_depth_reached');
                }
                if ((string) $parent->id === (string) $category->id) {
                    throw new BadRequestHttpException('band_space.finance.category.own_parent');
                }
                $category->parent = $parent;
            }
        }

        $category->updateDatetime = $this->clock->now();

        if ($oldName !== $category->name) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::CategoryRenamed,
                resourceId: $category->id,
                actor: $user,
                payload: ['from' => $oldName, 'to' => $category->name],
            );
        }

        $this->changeSignal->changed($bandSpace, BandSpaceModule::Finance);

        $this->entityManager->flush();

        return $this->financeCategoryBuilder->buildItem(
            $category,
            $this->financeEntryRepository->countByCategory($category),
        );
    }
}
