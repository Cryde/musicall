<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Entity\User;
use App\Repository\BandSpace\BandSpaceFileVersionRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: BandSpaceFileVersionRepository::class)]
#[ORM\Table(name: 'band_space_file_version')]
#[ORM\UniqueConstraint(name: 'unique_band_space_file_version_number', columns: ['band_space_file_id', 'version_number'])]
#[Vich\Uploadable]
class BandSpaceFileVersion
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpaceFile::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpaceFile $bandSpaceFile;

    #[ORM\Column(type: Types::INTEGER)]
    public int $versionNumber = 1;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $createdBy;

    #[ORM\Column(type: Types::STRING, length: 191)]
    public string $mimeType;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    public ?int $size = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $storagePath = null;

    #[Vich\UploadableField(mapping: 'band_space_file', fileNameProperty: 'storagePath', size: 'size')]
    public ?File $uploadedFile = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }

    public function setUploadedFile(?File $file = null): void
    {
        $this->uploadedFile = $file;
        if ($file instanceof \Symfony\Component\HttpFoundation\File\File) {
            $this->updateDatetime = new DatePoint();
        }
    }
}
