<?php

declare(strict_types=1);

namespace App\State\Processor\Musician;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Musician\MusicianProfileEdit;
use App\ApiResource\Musician\MusicianProfileEditInstrument;
use App\Entity\Musician\MusicianProfile;
use App\Entity\Musician\MusicianProfileInstrument;
use App\Entity\User;
use App\Enum\Musician\AvailabilityStatus;
use App\Enum\Musician\SkillLevel;
use App\Repository\Attribute\InstrumentRepository;
use App\Repository\Attribute\StyleRepository;
use App\Service\Musician\MusicianBandWriter;
use App\State\Provider\Musician\MusicianProfileEditProvider;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<MusicianProfileEdit, MusicianProfileEdit>
 */
readonly class MusicianProfileEditProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private EntityManagerInterface $entityManager,
        private InstrumentRepository $instrumentRepository,
        private StyleRepository $styleRepository,
        private MusicianProfileEditProvider $provider,
        private MusicianBandWriter $bandWriter,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MusicianProfileEdit
    {
        /** @var MusicianProfileEdit $data */
        /** @var User $user */
        $user = $this->security->getUser();
        $profile = $user->musicianProfile;

        if (!$profile) {
            throw new NotFoundHttpException('profile.musician.not_found');
        }

        $this->bandWriter->write($profile, $data->bands);
        $this->updateProfile($profile, $data);

        return $this->provider->provide($operation, $uriVariables, $context);
    }

    private function updateProfile(MusicianProfile $profile, MusicianProfileEdit $data): void
    {
        // Availability status
        if ($data->availabilityStatus !== null) {
            $status = AvailabilityStatus::tryFrom($data->availabilityStatus);
            $profile->availabilityStatus = $status;
        }

        if ($data->instruments !== null) {
            $this->replaceInstruments($profile, $data->instruments);
        }
        if ($data->styleIds !== null) {
            $this->replaceStyles($profile, $data->styleIds);
        }

        $profile->updateDatetime = $this->clock->now();
        $this->entityManager->flush();
    }

    /**
     * @param MusicianProfileEditInstrument[] $instruments
     */
    private function replaceInstruments(MusicianProfile $profile, array $instruments): void
    {
        // Remove existing instruments and flush first to avoid unique constraint violation
        // (Doctrine processes INSERTs before DELETEs in the same flush)
        foreach ($profile->instruments->toArray() as $instrument) {
            $profile->removeInstrument($instrument);
        }
        $this->entityManager->flush();

        foreach ($instruments as $instrumentInput) {
            $instrument = $this->instrumentRepository->find($instrumentInput->instrumentId);
            if (!$instrument instanceof \App\Entity\Attribute\Instrument) {
                continue;
            }

            $skillLevel = SkillLevel::tryFrom($instrumentInput->skillLevel);
            if (!$skillLevel) {
                continue;
            }

            $profileInstrument = new MusicianProfileInstrument();
            $profileInstrument->instrument = $instrument;
            $profileInstrument->skillLevel = $skillLevel;
            $profile->addInstrument($profileInstrument);
        }
    }

    /**
     * @param string[] $styleIds
     */
    private function replaceStyles(MusicianProfile $profile, array $styleIds): void
    {
        foreach ($profile->styles->toArray() as $style) {
            $profile->removeStyle($style);
        }

        foreach ($styleIds as $styleId) {
            $style = $this->styleRepository->find($styleId);
            if ($style instanceof \App\Entity\Attribute\Style) {
                $profile->addStyle($style);
            }
        }
    }
}
