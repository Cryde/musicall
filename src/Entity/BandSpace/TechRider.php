<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Entity\User;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Repository\BandSpace\TechRiderRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

/**
 * A technical rider: the document a band sends to a venue before a show.
 *
 * Unlike every other Band Space document this one is read by someone outside the band,
 * which is why it carries its author and why archiving is preferred to deletion.
 */
#[ORM\Entity(repositoryClass: TechRiderRepository::class)]
#[ORM\Table(name: 'band_space_tech_rider')]
#[ORM\Index(name: 'idx_tech_rider_band_archive', columns: ['band_space_id', 'archive_datetime'])]
class TechRider
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpace $bandSpace;

    /**
     * Nullable so deleting the author does not take the rider with them: the band still
     * needs the document. Same shape as BandSpaceFile::$createdBy.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $createdBy;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $name;

    /** What the PDF prints in and what the plot writes in (#1498). Changing it rewrites nothing already written. */
    #[ORM\Column(type: Types::STRING, length: 2, enumType: TechRiderLanguage::class, options: ['default' => 'fr'])]
    public TechRiderLanguage $language = TechRiderLanguage::French;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $archiveDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    /** @var Collection<int, TechRiderItem> */
    #[ORM\OneToMany(targetEntity: TechRiderItem::class, mappedBy: 'techRider', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    public Collection $items;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->items = new ArrayCollection();
    }

    public function isArchived(): bool
    {
        return $this->archiveDatetime instanceof DateTimeImmutable;
    }
}
