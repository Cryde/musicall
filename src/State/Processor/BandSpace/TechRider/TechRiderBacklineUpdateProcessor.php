<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\TechRider\TechRiderBacklineList;
use App\ApiResource\BandSpace\TechRider\TechRiderItemResource;
use App\Entity\User;
use App\Enum\BandSpace\TechRiderItemType;
use App\Procedure\BandSpace\TechRiderBacklineReplaceProcedure;
use App\Security\BandSpace\TechRiderItemWriteChecker;
use App\Service\Builder\BandSpace\TechRider\TechRiderItemBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProcessorInterface<TechRiderBacklineList, TechRiderItemResource>
 */
readonly class TechRiderBacklineUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private TechRiderItemWriteChecker $itemWriteChecker,
        private TechRiderBacklineReplaceProcedure $replaceProcedure,
        private TechRiderItemBuilder $itemBuilder,
        private Security $security,
    ) {
    }

    /**
     * @param TechRiderBacklineList $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): TechRiderItemResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [, , $item] = $this->itemWriteChecker->checkItemForWrite(
            (string) $uriVariables['bandSpaceId'],
            (string) $uriVariables['riderId'],
            (string) $uriVariables['itemId'],
            $user,
            TechRiderItemType::Backline,
        );

        $this->itemWriteChecker->assertUnchangedSince($item, $data->updateDatetime, 'band_space.tech_rider.backline.stale');

        // The activity row and the timestamp are written inside the procedure's transaction.
        $this->replaceProcedure->replace($item, $data->rows, $user);

        return $this->itemBuilder->buildItem($item);
    }
}
