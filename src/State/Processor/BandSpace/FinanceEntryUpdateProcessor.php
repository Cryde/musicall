<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Finance\FinanceEntryResource;
use App\Entity\BandSpace\FinanceEntry;
use App\Entity\User;
use App\Exception\TranslatableHttpException;
use App\Enum\BandSpace\BandSpaceFinanceActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Service\BandSpace\BandSpaceChangeSignal;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use App\Enum\BandSpace\FinanceEntryStatus;
use App\Enum\BandSpace\FinanceEntryType;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\BandSpace\FinanceCategoryRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Repository\BandSpace\FinanceEntrySplitRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\Builder\BandSpace\FinanceEntryBuilder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<FinanceEntryResource, FinanceEntryResource>
 */
readonly class FinanceEntryUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private FinanceEntryRepository $financeEntryRepository,
        private FinanceCategoryRepository $financeCategoryRepository,
        private BandSpaceMembershipRepository $bandSpaceMembershipRepository,
        private FinanceEntrySplitRepository $financeEntrySplitRepository,
        private FinanceEntryBuilder $financeEntryBuilder,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private Security $security,
        private RequestStack $requestStack,
        private BandSpaceChangeSignal $changeSignal,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param FinanceEntryResource $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FinanceEntryResource
    {
        /** @var User $user */
        $user = $this->security->getUser();

        [$bandSpace, $currentMembership] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $entry = $this->financeEntryRepository->findOneByIdAndBandSpace($data->id, $bandSpace);
        if (!$entry instanceof \App\Entity\BandSpace\FinanceEntry) {
            throw new NotFoundHttpException('band_space.finance.entry.not_found');
        }

        if ($entry->scope === FinanceEntryScope::Personal && $entry->member?->user->id !== $user->id) {
            throw new AccessDeniedHttpException('band_space.finance.entry.update_not_owner');
        }
        $wasBandEntry = $entry->scope !== FinanceEntryScope::Personal;

        $requestPayload = $this->requestStack->getCurrentRequest()?->toArray() ?? [];

        $oldStatus = $entry->status;
        $oldLabel = $entry->label;
        $oldAmount = $entry->amount;
        $oldDate = $entry->date->format('Y-m-d');
        $oldCategoryId = (string) $entry->category->id;
        $oldCategoryName = $entry->category->name;

        if (array_key_exists('status', $requestPayload)) {
            $newStatus = FinanceEntryStatus::from($data->status);
            if ($newStatus !== $entry->status && !$entry->status->canTransitionTo($newStatus)) {
                throw new TranslatableHttpException(
                    Response::HTTP_BAD_REQUEST,
                    'band_space.finance.entry.status_transition_forbidden',
                    ['from' => $entry->status->label(), 'to' => $newStatus->label()],
                );
            }
            $entry->status = $newStatus;
        }

        $protectedFields = ['amount', 'amount_min', 'amount_max', 'type', 'category_id', 'date', 'label', 'scope', 'member_id'];
        if ($entry->status === FinanceEntryStatus::Paid) {
            foreach ($protectedFields as $field) {
                if (array_key_exists($field, $requestPayload)) {
                    throw new UnprocessableEntityHttpException('band_space.finance.entry.paid_read_only');
                }
            }
        }

        if (array_key_exists('label', $requestPayload)) {
            $entry->label = $data->label;
        }

        if (array_key_exists('type', $requestPayload)) {
            $entry->type = FinanceEntryType::from($data->type);
        }

        if (array_key_exists('amount', $requestPayload)) {
            $entry->amount = $data->amount;
        }

        if (array_key_exists('amount_min', $requestPayload)) {
            $entry->amountMin = $data->amountMin;
        }

        if (array_key_exists('amount_max', $requestPayload)) {
            $entry->amountMax = $data->amountMax;
        }

        if (array_key_exists('date', $requestPayload)) {
            $entry->date = new DateTimeImmutable($data->date);
        }

        if (array_key_exists('scope', $requestPayload)) {
            $entry->scope = FinanceEntryScope::from($data->scope);
        }

        if (array_key_exists('category_id', $requestPayload)) {
            $category = $this->financeCategoryRepository->findOneByIdAndBandSpace($data->categoryId, $bandSpace);
            if (!$category instanceof \App\Entity\BandSpace\FinanceCategory) {
                throw new NotFoundHttpException('band_space.finance.category.not_found');
            }
            $entry->category = $category;
        }

        if (array_key_exists('member_id', $requestPayload)) {
            if ($data->memberId !== null) {
                $member = $this->bandSpaceMembershipRepository->findOneByIdAndBandSpace($data->memberId, $bandSpace);
                if (!$member instanceof \App\Entity\BandSpace\BandSpaceMembership) {
                    throw new NotFoundHttpException('band_space.member.not_found');
                }
                $entry->member = $member;
            } else {
                $entry->member = null;
            }
        }

        if ($entry->scope === FinanceEntryScope::Personal && !$entry->member instanceof \App\Entity\BandSpace\BandSpaceMembership) {
            $entry->member = $currentMembership;
        }

        $entry->updateDatetime = $this->clock->now();

        $this->recordChanges(
            $entry,
            $user,
            $oldStatus,
            $oldLabel,
            $oldAmount,
            $oldDate,
            $oldCategoryId,
            $oldCategoryName,
        );

        // The band list changes when a band entry is edited, made personal or made a band one.
        if ($wasBandEntry || $entry->scope !== FinanceEntryScope::Personal) {
            $this->changeSignal->changed($bandSpace, BandSpaceModule::Finance);
        }

        $this->entityManager->flush();

        $splitWarning = false;
        if ($entry->amount !== null) {
            $splitSum = $this->financeEntrySplitRepository->getSumByEntry($entry);
            $splitWarning = $splitSum > 0 && $splitSum !== $entry->amount;
        }

        return $this->financeEntryBuilder->buildItem($entry, $splitWarning);
    }

    private function recordChanges(
        FinanceEntry $entry,
        User $user,
        FinanceEntryStatus $oldStatus,
        string $oldLabel,
        ?int $oldAmount,
        string $oldDate,
        string $oldCategoryId,
        string $oldCategoryName,
    ): void {
        // A personal entry writes nothing to the band wide journal. The payloads below carry the
        // label and the amount, and that journal is readable by every member, so recording them
        // would hand back through the feed exactly what the read rules now keep private. Not
        // recorded rather than recorded and hidden: what is never written cannot leak later through
        // an export, a log or an endpoint nobody has written yet.
        if ($entry->scope === FinanceEntryScope::Personal) {
            return;
        }

        if ($oldStatus !== $entry->status) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $entry->category->bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::EntryStatusChanged,
                resourceId: $entry->id,
                actor: $user,
                payload: ['from' => $oldStatus->value, 'to' => $entry->status->value],
            );
        }

        if ($oldLabel !== $entry->label) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $entry->category->bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::EntryLabelChanged,
                resourceId: $entry->id,
                actor: $user,
                payload: ['from' => $oldLabel, 'to' => $entry->label],
            );
        }

        if ($oldAmount !== $entry->amount) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $entry->category->bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::EntryAmountChanged,
                resourceId: $entry->id,
                actor: $user,
                payload: ['from' => $oldAmount, 'to' => $entry->amount],
            );
        }

        $newDate = $entry->date->format('Y-m-d');
        if ($oldDate !== $newDate) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $entry->category->bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::EntryDateChanged,
                resourceId: $entry->id,
                actor: $user,
                payload: ['from' => $oldDate, 'to' => $newDate],
            );
        }

        $newCategoryId = (string) $entry->category->id;
        if ($oldCategoryId !== $newCategoryId) {
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $entry->category->bandSpace,
                module: BandSpaceModule::Finance,
                type: BandSpaceFinanceActivityType::EntryCategoryChanged,
                resourceId: $entry->id,
                actor: $user,
                payload: [
                    'from_id' => $oldCategoryId,
                    'from_name' => $oldCategoryName,
                    'to_id' => $newCategoryId,
                    'to_name' => $entry->category->name,
                ],
            );
        }
    }
}
