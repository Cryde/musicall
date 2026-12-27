<?php

declare(strict_types=1);

namespace App\Entity\Message;

use App\Entity\User;
use App\Repository\Message\MessageReactionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

/**
 * One member's one reaction to one chat message (#968).
 *
 * The emoji is stored as its ASCII key, never as the character: a quick pick's slug, any other
 * emoji's code points in hex (#1477). See ReactionEmoji.
 *
 * creationDatetime orders the chips by first appearance and the people behind one by when they
 * reacted (#1477). Nothing shows it.
 *
 * A member who leaves keeps their reactions, exactly as they keep their messages: the count on an
 * old message is a record of what the band thought at the time, and rewriting it when somebody walks
 * away would falsify history.
 */
#[ORM\Entity(repositoryClass: MessageReactionRepository::class)]
#[ORM\Table(name: 'message_reaction')]
#[ORM\UniqueConstraint(name: 'message_reaction_unique', columns: ['message_id', 'user_id', 'emoji'])]
#[ORM\Index(name: 'idx_message_reaction_user', columns: ['user_id'])]
class MessageReaction
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(nullable: false)]
    public Message $message;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $user;

    #[ORM\Column(type: Types::STRING, length: 64)]
    public string $emoji;

    // The default lets a release still running during a deploy insert without naming the column.
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    public \DateTimeImmutable $creationDatetime;

    public function __construct(Message $message, User $user, string $emoji)
    {
        $this->message = $message;
        $this->user = $user;
        $this->emoji = $emoji;
        $this->creationDatetime = new DatePoint();
    }
}
