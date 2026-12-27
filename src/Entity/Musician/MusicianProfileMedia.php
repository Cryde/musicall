<?php

declare(strict_types=1);

namespace App\Entity\Musician;

use App\Enum\Musician\MediaPlatform;
use App\Repository\Musician\MusicianProfileMediaRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: MusicianProfileMediaRepository::class)]
#[ORM\Table(name: 'user_musician_profile_media')]
#[Vich\Uploadable]
class MusicianProfileMedia
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: MusicianProfile::class, inversedBy: 'media')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public MusicianProfile $musicianProfile;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: MediaPlatform::class)]
    public MediaPlatform $platform;

    #[ORM\Column(type: Types::STRING, length: 500)]
    public string $url;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $embedId;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $title = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $thumbnailImageName = null;

    /** Never set, RemoteFileDownloader stores the thumbnail: this is how StoredFileRemover finds it. */
    #[Vich\UploadableField(mapping: 'media_thumbnail', fileNameProperty: 'thumbnailImageName')]
    public ?File $thumbnailImageFile = null;

    #[ORM\Column(type: Types::INTEGER)]
    public int $position = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }
}
