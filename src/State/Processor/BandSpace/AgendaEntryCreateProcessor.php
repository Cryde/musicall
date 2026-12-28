<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\AgendaEntryCreate;
use App\ApiResource\BandSpace\AgendaEntryResource;
use App\Entity\User;
use App\Procedure\BandSpace\AgendaEntryCreateProcedure;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\Chat\AgendaEntryChatPoster;
use App\Service\Builder\BandSpace\AgendaEntryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProcessorInterface<AgendaEntryCreate, AgendaEntryResource>
 */
readonly class AgendaEntryCreateProcessor implements ProcessorInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private AgendaEntryCreateProcedure $agendaEntryCreateProcedure,
        private AgendaEntryBuilder $agendaEntryBuilder,
        private Security $security,
        private AgendaEntryChatPoster $agendaEntryChatPoster,
    ) {
    }

    /**
     * @param AgendaEntryCreate $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AgendaEntryResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $entry = $this->agendaEntryCreateProcedure->create($data, $bandSpace, $user);
        $this->agendaEntryCreateProcedure->announce($entry, $user);

        // Built before the post, which can leave the entity manager closed when it fails.
        $result = $this->agendaEntryBuilder->buildItem($entry);
        if ($data->postToChat) {
            $this->agendaEntryChatPoster->post($entry, $user);
        }

        return $result;
    }
}
