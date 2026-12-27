<?php

declare(strict_types=1);

namespace App\Service\Procedure\Service;

use App\ApiResource\Service\MyServiceAudioInput;
use App\Entity\Service\Service;
use App\Entity\Service\ServiceAudio;
use App\Enum\Service\BeforeAfterSide;
use App\Service\File\StoredFileRemover;
use App\Service\File\StoredFileReplacer;
use App\Service\Service\ServiceAudioConverter;
use App\Service\Text\OptionalText;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\File;

/** Stores or removes one side of « Avant, après » (#1410). */
readonly class ServiceAudioProcedure
{
    public function __construct(
        private ServiceAudioConverter $converter,
        private EntityManagerInterface $entityManager,
        private StoredFileReplacer $storedFileReplacer,
        private StoredFileRemover $storedFileRemover,
        private OptionalText $optionalText,
    ) {
    }

    /**
     * An unreadable upload, or a storage that refuses it, leaves the stored sound as it was. A new row each time: the
     * web caches a sound under its `audio_id`.
     */
    public function store(Service $service, BeforeAfterSide $side, MyServiceAudioInput $input): ServiceAudio
    {
        /** @var File $upload validated */
        $upload = $input->file;
        $converted = $this->converter->convert($upload, $upload->getMimeType() ?? '');

        try {
            $audio = new ServiceAudio();
            $audio->side = $side;
            $audio->title = $this->optionalText->trimToNull($input->title);
            $audio->credit = $this->optionalText->trimToNull($input->credit);
            $audio->durationSeconds = $converted->durationSeconds;
            $audio->peaks = $converted->peaks;
            $audio->uploadedFile = $converted->file;
            $audio->service = $service;

            $this->storedFileReplacer->replace(
                ['service' => $service, 'side' => $side],
                $service->audioOn($side),
                $audio,
                'uploadedFile',
                static fn (?ServiceAudio $attached) => $service->setAudioOn($side, $attached),
            );
        } finally {
            if (is_file($converted->file->getPathname())) {
                unlink($converted->file->getPathname());
            }
        }

        return $audio;
    }

    public function remove(Service $service, BeforeAfterSide $side): void
    {
        $audio = $service->audioOn($side);
        if (!$audio instanceof ServiceAudio) {
            return;
        }

        $files = $this->storedFileRemover->pathsOf($audio);
        $service->setAudioOn($side, null);
        $this->entityManager->remove($audio);
        $this->entityManager->flush();
        $this->storedFileRemover->removeOrLog($files);
    }
}
