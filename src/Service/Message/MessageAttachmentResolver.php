<?php declare(strict_types=1);

namespace App\Service\Message;

use App\Date\CalendarDay;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Repository\Message\MessageAttachmentRepository;
use App\Service\Builder\BandSpace\ChatAgendaCardBuilder;
use App\Service\Builder\BandSpace\ChatTaskCardBuilder;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Turns attachment rows into the cards a chat message carries, and the synthetic identifiers a
 * client sends into the targets they name (#970).
 *
 * Everything here works on a whole set at once. A page of fifty messages costs one query for the
 * rows plus one per kind of target actually present, never one per message and never one per
 * attachment: resolving per message is the single mistake that would make a chat scroll expensive,
 * and the projection ChatMessageCollectionProvider reads exists precisely to avoid that class of
 * cost (#730).
 *
 * @phpstan-import-type AgendaCard from ChatAgendaCardBuilder
 * @phpstan-import-type TaskCard from ChatTaskCardBuilder
 *
 * @phpstan-type FileCard array{mime_type: string, size: int|null, version_number: int}
 */
readonly class MessageAttachmentResolver
{
    public function __construct(
        private MessageAttachmentRepository $messageAttachmentRepository,
        private ChatAgendaCardBuilder $agendaCardBuilder,
        private BandSpaceFileRepository $bandSpaceFileRepository,
        private ChatTaskCardBuilder $taskCardBuilder,
        private CalendarDay $calendarDay,
    ) {
    }

    /**
     * The cards of a page of messages, keyed by message id, as `$viewer` may see them.
     *
     * A card follows its target (#1048): it reads the target's current title whenever this reader can
     * see the target, since the card is a link to the item rather than a quote from it. The label
     * snapshotted when it was attached is the fallback, and it does two jobs: it keeps a card readable
     * once the target is deleted, and it is all a reader is shown of a target they cannot see, such as
     * another member's personal finance entry. That entry's later renames therefore never reach them,
     * which is the leak #970 closed. Which reader may see what is decided in one place,
     * MessageAttachmentRepository::findTargetTitles(), where #785 would add its own walls.
     *
     * `is_available` stays reader independent: it answers whether the target still exists, not whether
     * this reader can open it. False means the client renders the label with « (supprimé) » and no link.
     *
     * One query per kind of target present for the titles, plus one more only for the kinds where some
     * target came back without one, to tell a deleted target from a hidden one. Never one per message.
     *
     * An agenda card the reader can see also carries `agenda`, its date and availability (#1547), when
     * it names a date; see ChatAgendaCardBuilder for its fixed cost. A file card the reader can see
     * carries `file`, its current version (#1549), unless the file is in the bin: one more query. A task
     * card the reader can see carries `task` (#1550): one more query, see ChatTaskCardBuilder.
     *
     * @param string[] $messageIds
     *
     * @return array<string, list<array{type: string, target_id: string, label: string, is_available: bool, agenda?: AgendaCard, file?: FileCard, task?: TaskCard}>>
     */
    public function resolveForMessages(array $messageIds, string $bandSpaceId, BandSpaceMembership $viewer): array
    {
        $rowsByMessage = $this->messageAttachmentRepository->findByMessageIds($messageIds);
        if ($rowsByMessage === []) {
            return [];
        }

        $idsByType = [];
        foreach ($rowsByMessage as $rows) {
            foreach ($rows as $row) {
                $idsByType[$row['type']->value][] = mb_strtolower($row['targetId']);
            }
        }

        $titlesByType = $this->titlesByType($idsByType, $bandSpaceId, $viewer);
        $existingByType = $this->untitledTargetsThatExist($idsByType, $titlesByType, $bandSpaceId);
        $agendaCards = $this->agendaCardsFor($rowsByMessage, $titlesByType, $viewer);
        $fileCards = $this->bandSpaceFileRepository->findLiveCurrentVersions($this->visibleIdsOf(BandSpaceSearchResultType::File, $titlesByType), $bandSpaceId);
        $taskCards = $this->taskCardBuilder->build($this->visibleIdsOf(BandSpaceSearchResultType::Task, $titlesByType), $viewer->bandSpace);

        $cardsByMessage = [];
        foreach ($rowsByMessage as $messageId => $rows) {
            foreach ($rows as $row) {
                $type = $row['type']->value;
                $targetId = mb_strtolower($row['targetId']);
                $title = $titlesByType[$type][$targetId] ?? null;

                $card = [
                    'type' => $type,
                    'target_id' => $row['targetId'],
                    'label' => $title ?? $row['label'],
                    'is_available' => $title !== null || isset($existingByType[$type][$targetId]),
                ];
                $agendaKey = $this->agendaCardBuilder->key($targetId, $row['agendaOccurrenceDate']);
                if ($row['type'] === BandSpaceSearchResultType::Agenda && isset($agendaCards[$agendaKey])) {
                    $card['agenda'] = $agendaCards[$agendaKey];
                }
                if ($row['type'] === BandSpaceSearchResultType::File && isset($fileCards[$targetId])) {
                    $card['file'] = $fileCards[$targetId];
                }
                if ($row['type'] === BandSpaceSearchResultType::Task && isset($taskCards[$targetId])) {
                    $card['task'] = $taskCards[$targetId];
                }
                $cardsByMessage[$messageId][] = $card;
            }
        }

        return $cardsByMessage;
    }

    /**
     * Only for the agenda cards whose title came back: details follow the live title (#1048), so a
     * deleted entry or one hidden from this reader stays a plain chip.
     *
     * @param array<string, list<array{type: BandSpaceSearchResultType, targetId: string, label: string, agendaOccurrenceDate: string|null}>> $rowsByMessage
     * @param array<string, array<string, string>> $titlesByType
     *
     * @return array<string, AgendaCard>
     */
    private function agendaCardsFor(array $rowsByMessage, array $titlesByType, BandSpaceMembership $viewer): array
    {
        $visibleTitles = $titlesByType[BandSpaceSearchResultType::Agenda->value] ?? [];
        $cards = [];
        foreach ($rowsByMessage as $rows) {
            foreach ($rows as $row) {
                $entryId = mb_strtolower($row['targetId']);
                if ($row['type'] === BandSpaceSearchResultType::Agenda && isset($visibleTitles[$entryId])) {
                    $cards[] = ['entryId' => $entryId, 'storedDate' => $row['agendaOccurrenceDate']];
                }
            }
        }

        return $this->agendaCardBuilder->build($cards, $viewer);
    }

    /**
     * The targets of one kind whose title came back, the only ones a card shows details of (#1048): a
     * deleted target or one hidden from this reader stays a plain chip.
     *
     * @param array<string, array<string, string>> $titlesByType
     *
     * @return list<string> lower-cased ids
     */
    private function visibleIdsOf(BandSpaceSearchResultType $type, array $titlesByType): array
    {
        return array_map('strval', array_keys($titlesByType[$type->value] ?? []));
    }

    /**
     * Of the targets the title lookup did not return, the ones that still exist: hidden from this
     * reader rather than deleted. Asked only for the kinds that have such targets, which on a normal
     * page is none.
     *
     * @param array<string, string[]> $idsByType
     * @param array<string, array<string, string>> $titlesByType
     *
     * @return array<string, array<string, true>> type value => (lower-cased target id => true)
     */
    private function untitledTargetsThatExist(array $idsByType, array $titlesByType, string $bandSpaceId): array
    {
        $existingByType = [];
        foreach ($idsByType as $typeValue => $targetIds) {
            $untitled = array_values(array_unique(array_filter(
                $targetIds,
                static fn (string $targetId): bool => !isset($titlesByType[$typeValue][$targetId]),
            )));
            if ($untitled === []) {
                continue;
            }

            $existingByType[$typeValue] = $this->messageAttachmentRepository->findExistingTargetIds(
                BandSpaceSearchResultType::from($typeValue),
                $untitled,
                $bandSpaceId,
            );
        }

        return $existingByType;
    }

    /**
     * The targets a client named with the synthetic `<type>-<uuid>` identifiers BandSpaceSearchResult
     * hands it, in the order they were sent, with `occurrenceDate` the date an agenda card stores (#1547).
     *
     * An entry is null when the identifier is unusable or names nothing this member can reach in this
     * space, a date the entry has no occurrence on included, which is what both the validator and the
     * write path read as "refuse this one". Resolving here rather than trusting the client is what stops
     * a pasted URL (#972) reaching into a space the sender is not a member of.
     *
     * @param mixed[] $identifiers
     *
     * @return array<int, array{type: BandSpaceSearchResultType, targetId: string, label: string, occurrenceDate: string|null}|null>
     */
    public function resolveIdentifiers(array $identifiers, string $bandSpaceId, BandSpaceMembership $viewer): array
    {
        $parsed = array_map($this->parseIdentifier(...), array_values($identifiers));

        $idsByType = [];
        foreach ($parsed as $target) {
            if ($target !== null) {
                $idsByType[$target[0]->value][] = $target[1];
            }
        }

        $titlesByType = $this->titlesByType($idsByType, $bandSpaceId, $viewer);
        $datesToStore = $this->agendaDatesToStore($parsed, $titlesByType, $bandSpaceId);

        $resolved = [];
        foreach ($parsed as $index => $target) {
            $title = $target !== null ? ($titlesByType[$target[0]->value][$target[1]] ?? null) : null;
            $dateToStore = $datesToStore[$index] ?? null;
            $resolved[$index] = $target === null || $title === null || $dateToStore === false
                ? null
                : ['type' => $target[0], 'targetId' => $target[1], 'label' => $title, 'occurrenceDate' => $dateToStore];
        }

        return $resolved;
    }

    /**
     * The visible agenda targets sent with a date, checked by ChatAgendaCardBuilder::datesToStore().
     *
     * @param array<int, array{BandSpaceSearchResultType, string, string|null}|null> $parsed
     * @param array<string, array<string, string>> $titlesByType
     *
     * @return array<int, string|false|null>
     */
    private function agendaDatesToStore(array $parsed, array $titlesByType, string $bandSpaceId): array
    {
        $dated = [];
        foreach ($parsed as $index => $target) {
            if ($target !== null && $target[2] !== null && isset($titlesByType[$target[0]->value][$target[1]])) {
                $dated[$index] = ['entryId' => $target[1], 'date' => $target[2]];
            }
        }

        return $dated === [] ? [] : $this->agendaCardBuilder->datesToStore($bandSpaceId, $dated);
    }

    /**
     * The identifier a stored target is named by, the inverse of parseIdentifier().
     */
    public function identifierOf(BandSpaceSearchResultType $type, string $targetId, ?string $occurrenceDate): string
    {
        return $type->value . '-' . $targetId . ($occurrenceDate !== null ? '@' . $occurrenceDate : '');
    }

    /**
     * One query per kind of target present, and none at all when there is nothing to resolve.
     *
     * @param array<string, string[]> $idsByType
     *
     * @return array<string, array<string, string>> type value => (lower-cased target id => title)
     */
    private function titlesByType(array $idsByType, string $bandSpaceId, BandSpaceMembership $viewer): array
    {
        $titlesByType = [];
        foreach ($idsByType as $typeValue => $targetIds) {
            $titlesByType[$typeValue] = $this->messageAttachmentRepository->findTargetTitles(
                BandSpaceSearchResultType::from($typeValue),
                array_values(array_unique($targetIds)),
                $bandSpaceId,
                $viewer,
            );
        }

        return $titlesByType;
    }

    /**
     * `<type>-<uuid>`, split on the first hyphen because a uuid is full of them and no type value has
     * one. The uuid is checked here rather than left to the query, because nothing else checks the
     * shape of a target id before it is stored. Only an agenda target takes an `@<Y-m-d>` (#1547).
     *
     * @return array{BandSpaceSearchResultType, string, string|null}|null
     */
    private function parseIdentifier(mixed $identifier): ?array
    {
        if (!is_string($identifier)) {
            return null;
        }

        $at = strpos($identifier, '@');
        $date = $at === false ? null : substr($identifier, $at + 1);
        $parts = explode('-', $at === false ? $identifier : substr($identifier, 0, $at), 2);
        if (count($parts) !== 2) {
            return null;
        }

        $type = BandSpaceSearchResultType::tryFrom($parts[0]);
        if ($type === null || !Uuid::isValid($parts[1])) {
            return null;
        }
        if ($date !== null && ($type !== BandSpaceSearchResultType::Agenda || !$this->calendarDay->parse($date) instanceof DateTimeImmutable)) {
            return null;
        }

        return [$type, mb_strtolower($parts[1]), $date];
    }
}
