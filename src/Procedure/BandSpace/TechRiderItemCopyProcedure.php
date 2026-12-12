<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\TechRider\TechRiderItemCopier;
use Doctrine\ORM\EntityManagerInterface;

readonly class TechRiderItemCopyProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TechRiderItemRepository $itemRepository,
        private TechRiderItemCopier $itemCopier,
        private BandSpaceActivityRecorder $activityRecorder,
    ) {
    }

    /**
     * Appended, as a new section is. Recorded as an added section: the copy is an ordinary item,
     * which is all the feed and the app need to know.
     */
    public function copy(TechRiderItem $source, TechRider $target, User $actor): TechRiderItem
    {
        $copy = $this->itemCopier->copy($source, $target, $this->itemRepository->nextPosition($target));

        $this->activityRecorder->record(
            bandSpace: $target->bandSpace,
            module: BandSpaceModule::Rider,
            type: BandSpaceRiderActivityType::RiderItemAdded,
            resourceId: (string) $copy->id,
            actor: $actor,
            payload: ['rider_name' => $target->name, 'title' => $copy->title],
        );

        $this->entityManager->flush();

        return $copy;
    }
}
