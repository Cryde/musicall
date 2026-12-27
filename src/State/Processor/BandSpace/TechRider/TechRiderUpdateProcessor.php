<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\TechRider\TechRiderResource;
use App\Entity\BandSpace\TechRider;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Repository\BandSpace\TechRiderRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Security\BandSpace\TechRiderWriteGuard;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\BandSpaceChangeSignal;
use App\Service\Builder\BandSpace\TechRider\TechRiderBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<TechRiderResource, TechRiderResource>
 */
readonly class TechRiderUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private TechRiderWriteGuard $writeGuard,
        private TechRiderRepository $techRiderRepository,
        private BandSpaceActivityRecorder $activityRecorder,
        private BandSpaceChangeSignal $changeSignal,
        private TechRiderBuilder $techRiderBuilder,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param TechRiderResource $data
     *
     * Only `name` and `language` are mutable through PATCH. The other fields on TechRiderResource
     * are hydrated by the provider and ignored here, matching SetlistUpdateProcessor.
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): TechRiderResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $techRider = $this->techRiderRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$techRider instanceof TechRider) {
            throw new NotFoundHttpException('band_space.tech_rider.not_found');
        }

        $this->writeGuard->assertWritable($techRider);

        $language = TechRiderLanguage::from($data->language);
        // The dialog sends the name with the language, so a language change alone renamed nothing.
        $isLanguageChangeOnly = $data->name === $techRider->name && $language !== $techRider->language;

        $techRider->name = $data->name;
        $techRider->language = $language;
        $techRider->updateDatetime = $this->clock->now();

        if ($isLanguageChangeOnly) {
            $this->changeSignal->changed($bandSpace, BandSpaceModule::Rider);
        } else {
            $this->activityRecorder->record(
                bandSpace: $bandSpace,
                module: BandSpaceModule::Rider,
                type: BandSpaceRiderActivityType::RiderRenamed,
                resourceId: (string) $techRider->id,
                actor: $user,
                payload: ['name' => $techRider->name],
            );
        }

        $this->entityManager->flush();

        return $this->techRiderBuilder->buildItem($techRider);
    }
}
