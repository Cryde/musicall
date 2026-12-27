<?php

declare(strict_types=1);

namespace App\Entity\Message;

use App\Entity\BandSpace\BandSpaceMembership;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;

/** One answer a poll of the band chat offers (#1644). */
#[ORM\Entity]
#[ORM\Table(name: 'chat_poll_option')]
class ChatPollOption
{
    public const int MAX_LABEL_LENGTH = 100;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: ChatPoll::class, inversedBy: 'options')]
    #[ORM\JoinColumn(nullable: false)]
    public ChatPoll $poll;

    #[ORM\Column(type: Types::SMALLINT)]
    public int $position;

    /** Never empty, so a client that does not know the poll's kind can still show the answer. */
    #[ORM\Column(type: Types::STRING, length: self::MAX_LABEL_LENGTH)]
    public string $label;

    /** The member who added it to somebody else's poll, null for the creator's own. */
    #[ORM\ManyToOne(targetEntity: BandSpaceMembership::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?BandSpaceMembership $addedBy;

    /** @var Collection<int, ChatPollVote> */
    #[ORM\OneToMany(targetEntity: ChatPollVote::class, mappedBy: 'option', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $votes;

    public function __construct(ChatPoll $poll, int $position, string $label, ?BandSpaceMembership $addedBy = null)
    {
        $this->poll = $poll;
        $this->position = $position;
        $this->label = mb_trim($label);
        $this->addedBy = $addedBy;
        $this->votes = new ArrayCollection();
    }

    /** Two answers alike but for their case or the spaces around them are the same answer. */
    public static function comparableLabel(string $label): string
    {
        return mb_strtolower(mb_trim($label));
    }

    public function voteOf(BandSpaceMembership $membership): ?ChatPollVote
    {
        foreach ($this->votes as $vote) {
            if ((string) $vote->membership->id === (string) $membership->id) {
                return $vote;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function voterMembershipIds(): array
    {
        $membershipIds = [];
        foreach ($this->votes as $vote) {
            $membershipIds[] = (string) $vote->membership->id;
        }

        return $membershipIds;
    }
}
