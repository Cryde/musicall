<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\ApiResource\BandSpace\TechRider\Translation\RiderTranslations;
use App\Entity\BandSpace\TechRider;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\TechRider\TechRiderCopyTranslator;
use App\Service\BandSpace\TechRider\TechRiderItemCopier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

readonly class TechRiderDuplicateProcedure
{
    /** Matches the column length on TechRider::$name. */
    public const int MAX_NAME_LENGTH = 255;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceActivityRecorder $activityRecorder,
        private TechRiderItemCopier $itemCopier,
        private TechRiderCopyTranslator $copyTranslator,
    ) {
    }

    /**
     * Deep copies a rider, in one transaction.
     *
     * Deep is the whole point. A shallow copy that shared rows would not be a missing feature, it
     * would be data corruption: editing next year's patch list would silently rewrite last year's,
     * and the band would not find out until they looked at the archived document.
     *
     * A rider with seven items and 128 patch rows is 136 inserts, so the graph is built first and
     * flushed once rather than per entity.
     *
     * In another language than its source's, what the app wrote is translated on the way (#1521) and what the band
     * wrote is copied as it is.
     */
    public function duplicate(
        TechRider $source,
        ?string $name,
        User $actor,
        TechRiderLanguage $language,
        RiderTranslations $translations,
    ): TechRider {
        $isTranslated = $language !== $source->language;
        if ($isTranslated && !$this->copyTranslator->matches($source, $translations)) {
            throw new ConflictHttpException('band_space.tech_rider.duplicate.stale');
        }

        return $this->entityManager->wrapInTransaction(function () use ($source, $name, $actor, $language, $translations, $isTranslated): TechRider {
            $copy = new TechRider();
            $copy->bandSpace = $source->bandSpace;
            $copy->name = $name ?? $this->defaultName($source->name, $language);
            $copy->language = $language;
            // The person duplicating, not the original author: they are the one who made this rider.
            $copy->createdBy = $actor;
            // Always live, even from an archived source. Starting next year's rider from last
            // year's archived one is the main reason this endpoint exists, so producing another
            // archived rider would defeat it.
            $copy->archiveDatetime = null;

            $this->entityManager->persist($copy);

            foreach ($source->items as $sourceItem) {
                $copiedItem = $this->itemCopier->copy($sourceItem, $copy, $sourceItem->position);
                if ($isTranslated) {
                    $this->copyTranslator->translate($sourceItem, $copiedItem, $translations);
                }
            }

            $this->activityRecorder->record(
                bandSpace: $source->bandSpace,
                module: BandSpaceModule::Rider,
                type: BandSpaceRiderActivityType::RiderDuplicated,
                resourceId: (string) $copy->id,
                actor: $actor,
                payload: [
                    'name' => $copy->name,
                    'source_name' => $source->name,
                    'source_id' => (string) $source->id,
                ],
            );

            return $copy;
        });
    }

    /**
     * The source name is trimmed rather than the whole result, so the suffix survives: "(copie)"
     * is the part that tells a reader which of two identically named riders is the new one.
     */
    private function defaultName(string $sourceName, TechRiderLanguage $language): string
    {
        $suffix = $language->copySuffix();

        return mb_substr($sourceName, 0, self::MAX_NAME_LENGTH - mb_strlen($suffix)) . $suffix;
    }
}
