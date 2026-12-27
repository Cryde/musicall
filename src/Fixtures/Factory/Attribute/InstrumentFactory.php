<?php declare(strict_types=1);

namespace App\Fixtures\Factory\Attribute;

use Zenstruck\Foundry\Factory;
use App\Entity\Attribute\Instrument;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @codeCoverageIgnore
 *
 * @extends PersistentObjectFactory<Instrument>
 */
final class InstrumentFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'musicianName' => self::faker()->text(255),
            'name' => self::faker()->text(255),
            'slug' => self::faker()->text(255),
        ];
    }

    public function asGuitar(): self
    {
        return $this->with([
            'musicianName' => 'Guitariste',
            'name' => 'Guitare',
            'slug' => 'guitare',
        ]);
    }

    public function asUkulele(): self
    {
        return $this->with([
            'musicianName' => 'Joueur / Joueuse de Ukulélé',
            'name' => 'Ukulélé',
            'slug' => 'ukulele',
        ]);
    }

    public function asFlute(): self
    {
        return $this->with([
            'musicianName' => 'Flûtiste',
            'name' => 'Flûte',
            'slug' => 'flute',
        ]);
    }

    public function asSaxophone(): self
    {
        return $this->with([
            'musicianName' => 'Saxophoniste',
            'name' => 'Saxophone',
            'slug' => 'saxophone',
        ]);
    }

    public function asTrumpet(): self
    {
        return $this->with([
            'musicianName' => 'Trompettiste',
            'name' => 'Trompette',
            'slug' => 'trompette',
        ]);
    }

    public function asDidgeridoo(): self
    {
        return $this->with([
            'musicianName' => 'Joueur / Joueuse de Didjeridoo',
            'name' => 'Didjeridoo',
            'slug' => 'didgeridoo',
        ]);
    }

    public function asDjembe(): self
    {
        return $this->with([
            'musicianName' => 'Joueur / Joueuse de Djembé',
            'name' => 'Djembé',
            'slug' => 'djembe',
        ]);
    }

    public function asDJ(): self
    {
        return $this->with([
            'musicianName' => 'DJ',
            'name' => 'DJ',
            'slug' => 'dj',
        ]);
    }

    public function asDoubleBass(): self
    {
        return $this->with([
            'musicianName' => 'Contre-Bassiste',
            'name' => 'Contre-Basse',
            'slug' => 'contre-basse',
        ]);
    }

    public function asViolin(): self
    {
        return $this->with([
            'musicianName' => 'Violoniste',
            'name' => 'Violon',
            'slug' => 'violon',
        ]);
    }

    public function asCello(): self
    {
        return $this->with([
            'musicianName' => 'Violoncelliste',
            'name' => 'Violoncelle',
            'slug' => 'violoncelle',
        ]);
    }

    public function asPiano(): self
    {
        return $this->with([
            'musicianName' => 'Pianiste',
            'name' => 'Piano',
            'slug' => 'piano',
        ]);
    }

    public function asBass(): self
    {
        return $this->with([
            'musicianName' => 'Bassiste',
            'name' => 'Basse',
            'slug' => 'basse',
        ]);
    }

    public function asDrums(): self
    {
        return $this->with([
            'musicianName' => 'Batteur / Batteuse',
            'name' => 'Batterie',
            'slug' => 'batterie',
        ]);
    }

    public function asVocals(): self
    {
        return $this->with([
            'musicianName' => 'Chanteur / Chanteuse',
            'name' => 'Chant',
            'slug' => 'chant',
        ]);
    }

    public function asKeyboard(): self
    {
        return $this->with([
            'musicianName' => 'Claviériste',
            'name' => 'Clavier',
            'slug' => 'clavier',
        ]);
    }

    public function asBanjo(): self
    {
        return $this->with([
            'musicianName' => 'Joueur / Joueuse de Banjo',
            'name' => 'Banjo',
            'slug' => 'banjo',
        ]);
    }

    /**
     * Backing vocals as a line of their own, because a rider distinguishes them from lead vocals:
     * the reference document has members billed as "Bass - Backing Vocals". Chant alone could not
     * express that.
     */
    public function asBackingVocals(): self
    {
        return $this->with([
            'musicianName' => 'Choriste',
            'name' => 'Chœurs',
            'slug' => 'choeurs',
        ]);
    }

    public function asPercussion(): self
    {
        return $this->with([
            'musicianName' => 'Percussionniste',
            'name' => 'Percussions',
            'slug' => 'percussions',
        ]);
    }

    public function asHarmonica(): self
    {
        return $this->with([
            'musicianName' => 'Harmoniciste',
            'name' => 'Harmonica',
            'slug' => 'harmonica',
        ]);
    }

    public static function class(): string
    {
        return Instrument::class;
    }
}
