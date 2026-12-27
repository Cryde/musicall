<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Enum\BandSpace\FinanceEntryScope;
use App\Enum\BandSpace\FinanceEntryType;
use App\Enum\BandSpace\RecurrenceInterval;
use App\Repository\BandSpace\FinanceRecurrenceRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: FinanceRecurrenceRepository::class)]
#[ORM\Table(name: 'finance_recurrence')]
class FinanceRecurrence
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public FinanceCategory $category;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $label;

    #[ORM\Column(type: Types::STRING, nullable: false, enumType: FinanceEntryType::class)]
    public FinanceEntryType $type;

    #[ORM\Column(type: Types::BIGINT)]
    public int $amount;

    #[ORM\Column(type: Types::STRING, nullable: false, enumType: FinanceEntryScope::class)]
    public FinanceEntryScope $scope;

    #[ORM\Column(name: '`interval`', type: Types::STRING, nullable: false, enumType: RecurrenceInterval::class)]
    public RecurrenceInterval $interval;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $endDate;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $isActive = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    /** @var Collection<int, FinanceEntry> */
    #[ORM\OneToMany(targetEntity: FinanceEntry::class, mappedBy: 'recurrence')]
    public Collection $entries;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->entries = new ArrayCollection();
    }
}
