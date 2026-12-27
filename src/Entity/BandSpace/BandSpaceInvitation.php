<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Entity\User;
use App\Enum\BandSpace\InvitationStatus;
use App\Repository\BandSpace\BandSpaceInvitationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: BandSpaceInvitationRepository::class)]
#[ORM\Table(name: 'band_space_invitation')]
class BandSpaceInvitation
{
    /** How long an invitation can be accepted, which its email says too. */
    public const int LIFETIME_DAYS = 7;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpace $bandSpace;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $invitedBy;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $email;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?User $existingUser = null;

    /**
     * Invited by typing a username. The email is then the account's, which the inviter never saw,
     * so it must not reach them or the band (#1119).
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $invitedByUsername = false;

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    public string $token;

    #[ORM\Column(type: Types::STRING, length: 32, enumType: InvitationStatus::class)]
    public InvitationStatus $status = InvitationStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $expirationDatetime;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->expirationDatetime = $this->creationDatetime->modify(sprintf('+%d days', self::LIFETIME_DAYS));
    }

    /**
     * Who an activity names as the invitee: what the inviter typed, never the account's address.
     *
     * @return array<string, ?string>
     */
    public function inviteeActivityPayload(): array
    {
        return $this->invitedByUsername
            ? ['invited_username' => $this->existingUser?->username]
            : ['email' => $this->email];
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expirationDatetime < $now;
    }
}
