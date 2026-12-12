<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\TechRider\TechRiderItemResource;
use App\ApiResource\BandSpace\TechRider\TechRiderPatchList;
use App\Entity\User;
use App\Enum\BandSpace\TechRiderItemType;
use App\Procedure\BandSpace\TechRiderPatchListReplaceProcedure;
use App\Security\BandSpace\TechRiderItemWriteChecker;
use App\Service\Builder\BandSpace\TechRider\TechRiderItemBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProcessorInterface<TechRiderPatchList, TechRiderItemResource>
 */
readonly class TechRiderPatchListUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private TechRiderItemWriteChecker $itemWriteChecker,
        private TechRiderPatchListReplaceProcedure $replaceProcedure,
        private TechRiderItemBuilder $itemBuilder,
        private Security $security,
    ) {
    }

    /**
     * @param TechRiderPatchList $data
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
            TechRiderItemType::PatchList,
        );

        // Everything the save consists of, the revision check, the activity row and the timestamp
        // included, happens inside the procedure's transaction. Nothing is written here afterwards.
        $this->replaceProcedure->replace($item, $data->inputs, $data->outputs, $data->revision, $user);

        return $this->itemBuilder->buildItem($item);
    }
}
