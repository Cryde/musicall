<?php declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Repository\BandSpace\AgendaEntryAvailabilityRepository;
use App\Repository\BandSpace\AgendaEntryRepository;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\BandSpace\MemberAbsenceRepository;
use App\Service\BandSpace\AgendaAggregator;
use App\Service\BandSpace\AgendaAvailabilityContext;
use App\Service\BandSpace\AgendaAvailabilityTally;
use App\Service\BandSpace\AgendaDateRules;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * An agenda card in the chat (#1547): which date a new card stores, and what a card shows beyond its
 * title, every card of a page at once in a fixed number of queries. The tally is the agenda feed's.
 *
 * @phpstan-type AgendaCard array{occurrence_date: string, starts_at: string, ends_at: string|null, is_all_day: bool, location: string|null, status: string, asks_availability: bool, can_answer: bool, my_answer: string|null, totals: array{yes: int, no: int, absent: int, pending: int}|null}
 * @phpstan-type Occurrence array{entry: AgendaEntry, date: string, start: DateTimeImmutable, isCancelled: bool, showsTally: bool}
 */
readonly class ChatAgendaCardBuilder
{
    private const string UPCOMING = 'upcoming';
    private const string PAST = 'past';
    private const string CANCELLED = 'cancelled';

    public function __construct(
        private AgendaEntryRepository $agendaEntryRepository,
        private AgendaAggregator $agendaAggregator,
        private BandSpaceMembershipRepository $membershipRepository,
        private AgendaEntryAvailabilityRepository $availabilityRepository,
        private MemberAbsenceRepository $memberAbsenceRepository,
        private AgendaAvailabilityTally $availabilityTally,
        private AgendaDateRules $dateRules,
    ) {
    }

    /** Takes the lowercased entry id. */
    public function key(string $entryId, ?string $storedDate): string
    {
        return $entryId . '|' . $storedDate;
    }

    /**
     * For each target sent with a date: false when the entry has no live occurrence on it, else the
     * date to store, null for a one-off, whose date is read live.
     *
     * @param array<int, array{entryId: string, date: string}> $dated lowercased entry ids
     *
     * @return array<int, string|false|null>
     */
    public function datesToStore(string $bandSpaceId, array $dated): array
    {
        $entries = $this->entriesById($bandSpaceId, array_column($dated, 'entryId'));

        $datesToStore = [];
        foreach ($dated as $index => ['entryId' => $entryId, 'date' => $date]) {
            $entry = $entries[$entryId] ?? null;
            $datesToStore[$index] = $entry !== null && $this->agendaAggregator->occurrenceStartOn($entry, $date) instanceof DateTimeImmutable
                ? ($entry->recurrenceFrequency !== null ? $date : null)
                : false;
        }

        return $datesToStore;
    }

    /**
     * Cards the reader can see the entry of, keyed by key(). One that names no date is left out: a
     * recurring entry attached without one, or a date its series no longer has.
     *
     * @param list<array{entryId: string, storedDate: string|null}> $cards lowercased entry ids
     *
     * @return array<string, AgendaCard>
     */
    public function build(array $cards, BandSpaceMembership $viewer): array
    {
        if ($cards === []) {
            return [];
        }

        $bandSpace = $viewer->bandSpace;
        $entries = $this->entriesById((string) $bandSpace->id, array_column($cards, 'entryId'));

        $occurrences = [];
        foreach ($cards as $card) {
            $entry = $entries[$card['entryId']] ?? null;
            $occurrence = $entry instanceof AgendaEntry ? $this->occurrenceOf($entry, $card['storedDate']) : null;
            if ($occurrence !== null) {
                $occurrences[$this->key($card['entryId'], $card['storedDate'])] = $occurrence;
            }
        }

        $availability = $this->availabilityFor($occurrences, $viewer);
        $isWritable = !$bandSpace->isPendingDeletion();

        $built = [];
        foreach ($occurrences as $key => $occurrence) {
            $entry = $occurrence['entry'];
            $status = match (true) {
                $occurrence['isCancelled'] => self::CANCELLED,
                $this->dateRules->isPast($occurrence['date']) => self::PAST,
                default => self::UPCOMING,
            };
            $tally = $occurrence['showsTally'] ? $availability?->forOccurrence($entry, $occurrence['date']) : null;
            $end = $this->agendaAggregator->occurrenceEndFor($entry, $occurrence['start']);

            $built[$key] = [
                'occurrence_date' => $occurrence['date'],
                'starts_at' => self::atom($occurrence['start']),
                'ends_at' => $end instanceof DateTimeImmutable ? self::atom($end) : null,
                'is_all_day' => $entry->isAllDay,
                'location' => $entry->location,
                'status' => $status,
                'asks_availability' => $entry->askAvailability,
                'can_answer' => $tally !== null && $status === self::UPCOMING && $isWritable,
                'my_answer' => $tally['mine'] ?? null,
                'totals' => $tally['totals'] ?? null,
            ];
        }

        return $built;
    }

    /**
     * @param string[] $ids lowercased
     *
     * @return array<string, AgendaEntry> by lowercased id
     */
    private function entriesById(string $bandSpaceId, array $ids): array
    {
        $entries = [];
        foreach ($this->agendaEntryRepository->findWithExceptionsByIds($bandSpaceId, array_values(array_unique($ids))) as $entry) {
            $entries[mb_strtolower((string) $entry->id)] = $entry;
        }

        return $entries;
    }

    /**
     * A one-off is read on its own date, live; an occurrence on the date stored with the card.
     *
     * @return Occurrence|null
     */
    private function occurrenceOf(AgendaEntry $entry, ?string $storedDate): ?array
    {
        $date = $storedDate ?? ($entry->recurrenceFrequency === null ? $this->dateRules->occurrenceDateOf($entry->eventDatetime) : null);
        if ($date === null) {
            return null;
        }
        $start = $this->agendaAggregator->ruleStartOn($entry, $date);
        if (!$start instanceof DateTimeImmutable) {
            return null;
        }
        $isCancelled = $this->dateRules->isCancelledOn($entry, $date);

        // A cancelled date and an entry that stopped asking show no tally: the answers are kept, not shown.
        return ['entry' => $entry, 'date' => $date, 'start' => $start, 'isCancelled' => $isCancelled, 'showsTally' => $entry->askAvailability && !$isCancelled];
    }

    /**
     * @param array<string, Occurrence> $occurrences
     */
    private function availabilityFor(array $occurrences, BandSpaceMembership $viewer): ?AgendaAvailabilityContext
    {
        $entries = [];
        $dates = [];
        foreach ($occurrences as $occurrence) {
            if ($occurrence['showsTally']) {
                $entries[(string) $occurrence['entry']->id] = $occurrence['entry'];
                $dates[] = $occurrence['date'];
            }
        }
        if ($dates === []) {
            return null;
        }
        $from = new DateTimeImmutable(min($dates));
        $to = new DateTimeImmutable(max($dates));

        return new AgendaAvailabilityContext(
            $this->membershipRepository->findActiveIdsByBandSpace($viewer->bandSpace),
            // Answers on the exact dates rather than the span: two cards a year apart would read a year of them.
            $this->availabilityRepository->findForEntriesOn(array_values($entries), array_values(array_unique($dates))),
            $this->memberAbsenceRepository->findOverlappingForBand($viewer->bandSpace, $from, $to),
            (string) $viewer->id,
            $this->availabilityTally,
        );
    }

    private static function atom(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }
}
