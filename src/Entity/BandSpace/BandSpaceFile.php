<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Entity\User;
use App\Repository\BandSpace\BandSpaceFileRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: BandSpaceFileRepository::class)]
#[ORM\Table(name: 'band_space_file')]
#[ORM\Index(name: 'idx_band_space_file_band_archived', columns: ['band_space_id', 'archive_datetime'])]
class BandSpaceFile
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpace $bandSpace;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $createdBy;

    #[ORM\ManyToOne(targetEntity: BandSpaceFolder::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?BandSpaceFolder $folder = null;

    #[ORM\ManyToOne(targetEntity: BandSpaceFileVersion::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?BandSpaceFileVersion $currentVersion = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $originalName;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $archiveDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    /**
     * @var Collection<int, BandSpaceFileTag>
     */
    #[ORM\ManyToMany(targetEntity: BandSpaceFileTag::class)]
    #[ORM\JoinTable(name: 'band_space_file_to_tag')]
    public Collection $tags;

    public function isArchived(): bool
    {
        return $this->archiveDatetime instanceof DateTimeImmutable;
    }

    /**
     * Chat media the storage refused to delete, waiting for app:band-space:purge (#1576): no member may see it nor bring
     * it back. ChatMediaStore archives it at a date before its creation, which nothing a member does can produce.
     */
    public function isAwaitingPurge(): bool
    {
        return $this->archiveDatetime instanceof DateTimeImmutable && $this->archiveDatetime < $this->creationDatetime;
    }

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->tags = new ArrayCollection();
    }
}
