<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Repository\BandSpace\LyricsRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

/**
 * A song's lyrics, apart from the song so a band can write them before the song exists (#1264).
 * The link is only mapped on this side: an inverse OneToOne on Song would load on every song hydrated.
 */
#[ORM\Entity(repositoryClass: LyricsRepository::class)]
#[ORM\Table(name: 'band_space_lyrics')]
class Lyrics
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BandSpace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public BandSpace $bandSpace;

    #[ORM\OneToOne(targetEntity: Song::class)]
    #[ORM\JoinColumn(unique: true, nullable: true, onDelete: 'SET NULL')]
    public ?Song $song = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $title;

    /** ChordPro, with singers as `<span singer="@[userId]">` (#1055). See ChordProParser. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $content = null;

    /** Bumped on every real change, so a save from a stale copy is refused rather than lost. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    public int $version = 1;

    /** In the Corbeille. Archiving unlinks, so a song never points at lyrics in the trash. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $archiveDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updateDatetime = null;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }

    /** Blank lyrics are stored as none, so they read as « no lyrics » everywhere, has_lyrics included. */
    public static function storedContent(?string $content): ?string
    {
        return trim((string) $content) === '' ? null : $content;
    }

    /**
     * Only a real change moves the revision: saving the same text again loses nobody any work.
     *
     * @return bool whether the text changed
     */
    public function replaceContent(?string $content, \DateTimeImmutable $now): bool
    {
        $content = self::storedContent($content);
        if ($content === $this->content) {
            return false;
        }

        $this->content = $content;
        ++$this->version;
        $this->updateDatetime = $now;

        return true;
    }
}
