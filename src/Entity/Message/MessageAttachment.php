<?php

declare(strict_types=1);

namespace App\Entity\Message;

use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Repository\Message\MessageAttachmentRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

/**
 * A Band Space object a chat message points at (#970): an agenda entry, a task, a note, a file, a
 * setlist, a song or a finance entry.
 *
 * Its own table rather than BandSpaceFileAttachment, which couples a *file* to a source and whose
 * coupling drives BandSpaceFileDeleteProcessor's 422 delete guard. A message mentioning a file in
 * passing must not make that file undeletable forever.
 *
 * `label` is the target's title, snapshotted when it was attached. That snapshot is what removes the
 * need for a delete guard here: the task can be deleted three months later and the message still
 * reads « Réparer l'ampli (supprimé) » instead of vanishing. It is also why there is no orphan prune
 * command, unlike the file version: an orphan row is harmless and pruning it would destroy the only
 * surviving record of what was linked.
 *
 * `target_id` carries no foreign key, by design: the column is polymorphic.
 */
#[ORM\Entity(repositoryClass: MessageAttachmentRepository::class)]
#[ORM\Table(name: 'message_attachment')]
#[ORM\UniqueConstraint(name: 'message_attachment_unique', columns: ['message_id', 'target_type', 'target_id'])]
#[ORM\Index(name: 'idx_message_attachment_target', columns: ['target_type', 'target_id'])]
class MessageAttachment
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(nullable: false)]
    public Message $message;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: BandSpaceSearchResultType::class)]
    public BandSpaceSearchResultType $targetType;

    #[ORM\Column(type: Types::GUID)]
    public string $targetId;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $label;

    /**
     * The date an agenda card names (#1547), as the UTC day key availability answers and cancellations
     * use. Only for an occurrence of a recurring entry: a one-off's date is read live, so a moved event
     * never leaves a stale date behind.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $agendaOccurrenceDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    public function __construct(
        Message $message,
        BandSpaceSearchResultType $targetType,
        string $targetId,
        string $label,
        ?DateTimeImmutable $agendaOccurrenceDate = null,
    ) {
        $this->message = $message;
        $this->targetType = $targetType;
        $this->targetId = $targetId;
        $this->label = $label;
        $this->agendaOccurrenceDate = $agendaOccurrenceDate;
        $this->creationDatetime = new DatePoint();
    }
}
