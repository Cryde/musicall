<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Finance\FinanceBootstrapRequest;
use App\ApiResource\BandSpace\Finance\FinanceCategoryResource;
use App\Entity\BandSpace\FinanceCategory;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFinanceActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\FinanceDefaultCategory;
use App\Repository\BandSpace\FinanceCategoryRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\Builder\BandSpace\FinanceCategoryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @implements ProcessorInterface<FinanceBootstrapRequest, FinanceCategoryResource[]>
 */
readonly class FinanceBootstrapProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private FinanceCategoryRepository $financeCategoryRepository,
        private FinanceEntryRepository $financeEntryRepository,
        private FinanceCategoryBuilder $financeCategoryBuilder,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private Security $security,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param FinanceBootstrapRequest $data
     * @return FinanceCategoryResource[]
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        /** @var User $user */
        $user = $this->security->getUser();

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        if ($this->financeCategoryRepository->existsByBandSpace($bandSpace)) {
            $categories = $this->financeCategoryRepository->findByBandSpace($bandSpace);

            return $this->financeCategoryBuilder->buildFromList(
                $categories,
                $this->financeEntryRepository->countByCategories($categories),
            );
        }

        $categories = [];
        foreach (FinanceDefaultCategory::cases() as $position => $default) {
            $category = new FinanceCategory();
            $category->bandSpace = $bandSpace;
            $category->name = $default->trans($this->translator);
            $category->position = $position;

            $this->entityManager->persist($category);
            $categories[] = $category;
        }

        $this->entityManager->flush();

        $this->bandSpaceActivityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Finance,
            type: BandSpaceFinanceActivityType::CategoriesBootstrapped,
            actor: $user,
            payload: ['count' => count($categories)],
        );
        $this->entityManager->flush();

        return $this->financeCategoryBuilder->buildFromList($categories);
    }
}
