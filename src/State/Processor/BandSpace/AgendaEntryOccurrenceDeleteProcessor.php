<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\AgendaEntryResource;
use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryException;
use App\Date\CalendarDay;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceAgendaActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\AgendaEntryExceptionRepository;
use App\Repository\BandSpace\AgendaEntryRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\AgendaAggregator;
use App\Service\BandSpace\AgendaSeriesReconciler;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * DELETE /band_spaces/{bandSpaceId}/agenda-entries/{id}/occurrences/{occurrenceDate}
 *
 * Cancels a single occurrence of a recurring agenda entry by creating an
 * AgendaEntryException row. Idempotent: a duplicate call on the same date
 * returns 204 without creating a second row.
 *
 * @implements ProcessorInterface<AgendaEntryResource, void>
 */
readonly class AgendaEntryOccurrenceDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private AgendaEntryRepository $agendaEntryRepository,
        private AgendaEntryExceptionRepository $exceptionRepository,
        private AgendaSeriesReconciler $agendaSeriesReconciler,
        private AgendaAggregator $agendaAggregator,
        private BandSpaceActivityRecorder $activityRecorder,
        private Security $security,
        private RequestStack $requestStack,
        private CalendarDay $calendarDay,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param AgendaEntryResource $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $entry = $this->agendaEntryRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$entry instanceof AgendaEntry) {
            throw new NotFoundHttpException('band_space.agenda.entry.not_found');
        }

        if ($entry->recurrenceFrequency === null) {
            throw new UnprocessableEntityHttpException('band_space.agenda.entry.not_recurring');
        }

        // API Platform does not pass non-Link URI segments into $uriVariables;
        // Symfony's router does populate them as request attributes.
        $rawDate = (string) ($this->requestStack->getCurrentRequest()?->attributes->get('occurrenceDate') ?? '');
        $occurrenceDate = $this->parseDate($rawDate);

        $existing = $this->exceptionRepository->findOneByEntryAndDate($entry, $occurrenceDate);
        if ($existing instanceof AgendaEntryException) {
            return;
        }

        // Cancelling the last occurrence would leave a series that expands to nothing: it renders
        // nowhere, and the expanded agenda is the only place it can be reached from, so it could
        // never be edited or deleted again. Remove it outright instead, the way truncating a series
        // before its first occurrence already does. The cancellation itself is not written: it
        // would be cascaded away with the entry on the same flush.
        if (!$this->agendaSeriesReconciler->hasLiveOccurrence($entry, $occurrenceDate)) {
            $this->activityRecorder->record(
                bandSpace: $bandSpace,
                module: BandSpaceModule::Agenda,
                type: BandSpaceAgendaActivityType::EntryDeleted,
                resourceId: $entry->id,
                actor: $user,
                payload: ['title' => $entry->title],
            );

            $this->entityManager->remove($entry);
            $this->entityManager->flush();

            return;
        }

        $exception = new AgendaEntryException();
        $exception->agendaEntry = $entry;
        $exception->occurrenceDate = $occurrenceDate;

        $this->entityManager->persist($exception);
        // Cancelling one date changes the series, so it counts as an edit of the entry (#1046).
        $entry->updateDatetime = $this->clock->now();

        $occurrenceStart = $this->agendaAggregator->occurrenceStartOn($entry, $occurrenceDate->format('Y-m-d'));
        $this->activityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Agenda,
            type: BandSpaceAgendaActivityType::OccurrenceCancelled,
            resourceId: $entry->id,
            actor: $user,
            payload: [
                'title' => $entry->title,
                'occurrence_date' => $occurrenceDate->format('Y-m-d'),
                // The UTC key above is the day before the one members saw for a date between
                // midnight and 2 a.m. in Paris, so the sentence names this one (#1162).
                'occurrence_civil_date' => $occurrenceStart instanceof DateTimeImmutable
                    ? $this->agendaAggregator->civilDateOf($entry, $occurrenceStart)
                    : null,
            ],
        );

        $this->entityManager->flush();
    }

    /**
     * `createFromFormat` used to do this, and raised a ValueError on a null byte rather than
     * returning false (#934), so `.../occurrences/2026-01-01%00` was a 500. A path segment carries
     * the byte through where a query string no longer can, so this one had to be fixed here rather
     * than by the serializer decorator.
     */
    private function parseDate(string $raw): DateTimeImmutable
    {
        $parsed = $this->calendarDay->parse($raw);
        if (!$parsed instanceof DateTimeImmutable) {
            throw new BadRequestHttpException('band_space.agenda.occurrence_date_invalid');
        }

        return $parsed;
    }
}
