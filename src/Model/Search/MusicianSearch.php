<?php declare(strict_types=1);

namespace App\Model\Search;

use App\Entity\Attribute\Instrument;
use App\Entity\Attribute\Style;

class MusicianSearch
{
    public ?int $type = null;
    public ?Instrument $instrument = null;
    /** @var Style[] */
    public array $styles = [];
    /** A spoken language the announce welcomes; none keeps every announce. */
    public ?string $language = null;
    public ?float $latitude = null;
    public ?float $longitude = null;
    /** In km around the point; none keeps every distance, only sorted by it. */
    public ?int $radius = null;
    public int $page = 1;
    public int $limit = 12;

    public function hasPoint(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
