<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Entity\User;
use App\Repository\BandSpace\BandSpaceFileShareRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: BandSpaceFileShareRepository::class)]
#[ORM\Table(name: 'band_space_file_share')]
#[ORM\Index(name: 'idx_band_space_file_share_active', columns: ['band_space_file_id', 'revocation_datetime'])]
class BandSpaceFileShare
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpaceFile::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpaceFile $bandSpaceFile;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $createdBy;

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    public string $tokenHash;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $passwordHash = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $expiryDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $revocationDatetime = null;

    #[ORM\Column(type: Types::INTEGER)]
    public int $accessCount = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $lastAccessDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }

    public function isRevoked(): bool
    {
        return $this->revocationDatetime instanceof DateTimeImmutable;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiryDatetime instanceof DateTimeImmutable && $this->expiryDatetime <= $now;
    }
}
