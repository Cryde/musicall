<?php declare(strict_types=1);

namespace App\Entity\BandSpace;

use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Repository\BandSpace\TechRiderBacklineRowRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;

/**
 * One line of a backline list (#1467): a piece of gear, how many, and who brings it.
 *
 * A table of its own rather than the patch row's: the two share no column but the stage plot link,
 * and a channel or a microphone means nothing here.
 */
#[ORM\Entity(repositoryClass: TechRiderBacklineRowRepository::class)]
#[ORM\Table(name: 'band_space_tech_rider_backline_row')]
#[ORM\Index(name: 'idx_backline_row_item_pos', columns: ['tech_rider_item_id', 'position'])]
class TechRiderBacklineRow
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: TechRiderItem::class, inversedBy: 'backlineRows')]
    #[ORM\JoinColumn(name: 'tech_rider_item_id', nullable: false, onDelete: 'CASCADE')]
    public TechRiderItem $item;

    #[ORM\Column(type: Types::STRING, length: 120)]
    public string $name;

    #[ORM\Column(type: Types::SMALLINT)]
    public int $quantity = 1;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: TechRiderBacklineProvider::class, options: ['default' => 'venue'])]
    public TechRiderBacklineProvider $providedBy = TechRiderBacklineProvider::Venue;

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    public ?string $note = null;

    /** The stage plot element this line came from, a plain id inside the plot's JSON, as on a patch row. */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    public ?string $elementId = null;

    /** The key of the element's suggestion that made the line, so the plot shows it ticked. */
    #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
    public ?string $suggestion = null;

    #[ORM\Column(type: Types::INTEGER)]
    public int $position = 0;
}
