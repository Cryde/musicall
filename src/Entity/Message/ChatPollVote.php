<?php

declare(strict_types=1);

namespace App\Entity\Message;

use App\Entity\BandSpace\BandSpaceMembership;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;

/**
 * One member's choice of one answer (#1644). By membership rather than by user: the row outlives the
 * member's departure, so a closed poll keeps saying who chose what.
 */
#[ORM\Entity]
#[ORM\Table(name: 'chat_poll_vote')]
#[ORM\UniqueConstraint(name: 'chat_poll_vote_unique', columns: ['option_id', 'membership_id'])]
class ChatPollVote
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: ChatPollOption::class, inversedBy: 'votes')]
    #[ORM\JoinColumn(nullable: false)]
    public ChatPollOption $option;

    #[ORM\ManyToOne(targetEntity: BandSpaceMembership::class)]
    #[ORM\JoinColumn(nullable: false)]
    public BandSpaceMembership $membership;

    public function __construct(ChatPollOption $option, BandSpaceMembership $membership)
    {
        $this->option = $option;
        $this->membership = $membership;
    }
}
