<?php

declare(strict_types=1);

namespace App\Entity\User;

use App\Entity\User;
use App\Repository\User\UserNotificationPreferenceRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: UserNotificationPreferenceRepository::class)]
class UserNotificationPreference
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\OneToOne(targetEntity: User::class, inversedBy: 'notificationPreference')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $siteNews = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $weeklyRecap = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $messageReceived = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $publicationComment = true;

    /** Up votes on one's publications, in the bell only (#1081). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $publicationVote = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $forumReply = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $marketing = false;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $activityReminder = true;

    /** « Relancer » on a date (#1418), by email: reaches a member who has no app. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $bandAgendaReminder = true;

    /** Seen « en ligne » by bandmates and the people one messages while their chat is open (#1040, #1246). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $showOnlinePresence = true;

    /** « Vu » in direct conversations, both ways: off, one neither shows nor sees it (#1243). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $showReadReceipts = true;

    // Push categories (#1110), all on by default: a token only exists once the phone allowed notifications.
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushMessageReceived = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushPublicationComment = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushForumReply = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushModeration = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandChat = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandMention = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandTasks = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandAgenda = true;

    /** « Relancer » on a date (#1419): a direct ask, so its own switch, apart from new dates. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandAgendaReminder = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandFinance = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $pushBandMembership = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }
}
