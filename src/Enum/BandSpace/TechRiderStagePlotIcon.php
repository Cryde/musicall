<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * What can be placed on a stage plot.
 *
 * An enum rather than a table: the icons ship with the application, so a table would mean a
 * fixture to keep in sync and a join to read something static. The value is the slug, and the
 * slug is also the filename, so there is one string to get right per icon.
 *
 * Declared family by family, in the catalogue's order. Adding one means adding a case and rendering
 * its model's pictures (see the README beside them); TechRiderStagePlotIconArtworkTest fails if
 * either half is missing.
 */
enum TechRiderStagePlotIcon: string
{
    case DrumKit = 'drum_kit';
    case DrumKitJazz = 'drum_kit_jazz';
    case DrumKitDouble = 'drum_kit_double';
    case DrumKitElectronic = 'drum_kit_electronic';
    case KickDrum = 'kick_drum';
    case SnareDrum = 'snare_drum';
    case FloorTom = 'floor_tom';
    case HiHat = 'hi_hat';
    case CymbalStraight = 'cymbal_straight';
    case CymbalBoom = 'cymbal_boom';
    case DoublePedal = 'double_pedal';
    case DrumPad = 'drum_pad';
    case DrumStool = 'drum_stool';
    case DrumRug = 'drum_rug';
    case DrumShield = 'drum_shield';

    case Congas = 'congas';
    case Bongos = 'bongos';
    case Djembe = 'djembe';
    case Cajon = 'cajon';
    case Darbuka = 'darbuka';
    case Timbales = 'timbales';
    case FrameDrum = 'frame_drum';
    case Tambourine = 'tambourine';
    case Cowbell = 'cowbell';
    case PercussionTable = 'percussion_table';
    case MarkTree = 'mark_tree';
    case Gong = 'gong';
    case Timpani = 'timpani';
    case Xylophone = 'xylophone';
    case Vibraphone = 'vibraphone';

    case ElectricGuitar = 'electric_guitar';
    case ElectricGuitarSingleCut = 'electric_guitar_single_cut';
    case ElectricGuitarHollow = 'electric_guitar_hollow';
    case ElectricGuitarSlab = 'electric_guitar_slab';
    case AcousticGuitar = 'acoustic_guitar';
    case ClassicalGuitar = 'classical_guitar';
    case PedalSteel = 'pedal_steel';
    case BassGuitar = 'bass_guitar';
    case BassGuitar5 = 'bass_guitar_5';
    case AcousticBass = 'acoustic_bass';
    case DoubleBass = 'double_bass';

    case Violin = 'violin';
    case Viola = 'viola';
    case Cello = 'cello';
    case Harp = 'harp';
    case Banjo = 'banjo';
    case Mandolin = 'mandolin';
    case Ukulele = 'ukulele';
    case Bouzouki = 'bouzouki';
    case Oud = 'oud';
    case Sitar = 'sitar';

    case Keyboard = 'keyboard';
    case KeyboardDouble = 'keyboard_double';
    case Synth = 'synth';
    case ElectricPiano = 'electric_piano';
    case GrandPiano = 'grand_piano';
    case UprightPiano = 'upright_piano';
    case Organ = 'organ';
    case Accordion = 'accordion';
    case KeyboardStand = 'keyboard_stand';

    case Brass = 'brass';
    case Trumpet = 'trumpet';
    case Trombone = 'trombone';
    case FrenchHorn = 'french_horn';
    case Tuba = 'tuba';
    case SaxophoneAlto = 'saxophone_alto';
    case SaxophoneTenor = 'saxophone_tenor';
    case SaxophoneBaritone = 'saxophone_baritone';
    case Clarinet = 'clarinet';
    case Flute = 'flute';
    case Oboe = 'oboe';
    case Bassoon = 'bassoon';
    case Harmonica = 'harmonica';

    case GuitarAmp = 'guitar_amp';
    case GuitarStack = 'guitar_stack';
    case GuitarCombo = 'guitar_combo';
    case GuitarComboSmall = 'guitar_combo_small';
    case AcousticAmp = 'acoustic_amp';
    case BassAmp = 'bass_amp';
    case BassCombo = 'bass_combo';
    case BassCab = 'bass_cab';
    case KeyboardAmp = 'keyboard_amp';
    case Pedalboard = 'pedalboard';

    case DjDecks = 'dj_decks';
    case DjController = 'dj_controller';
    case Sampler = 'sampler';
    case DrumMachine = 'drum_machine';

    case VocalMic = 'vocal_mic';
    case InstrumentMic = 'instrument_mic';
    case DiBox = 'di_box';
    case WedgeMonitor = 'wedge_monitor';
    case InEarPack = 'in_ear_pack';
    case MixingDesk = 'mixing_desk';
    case IoRack = 'io_rack';

    case ParCan = 'par_can';
    case LightBar = 'light_bar';
    case Strobe = 'strobe';

    case PowerSocket = 'power_socket';
    case Riser = 'riser';
    case MusicStand = 'music_stand';
    case Laptop = 'laptop';
    case PersonMarker = 'person_marker';

    /** Directory only, so the path is built in one place and the tests can check it. */
    public const string IMAGE_DIRECTORY = 'images/band_space/stage_plot';

    /** @return list<string> for Assert\Choice, which cannot take an enum directly here. */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Under public/ and unhashed, unlike anything in assets/ which Vite fingerprints at build.
     * A stable path means the catalogue, the Plan and the PDF renderer all name the same file, and
     * the renderer reading from disk can predict the filename.
     */
    public function picturePath(TechRiderStagePlotPicture $picture): string
    {
        return sprintf('/%s/%s/%s.%s', self::IMAGE_DIRECTORY, $picture->value, $this->value, $picture->extension());
    }

    /** Its section of the catalogue. */
    public function family(): TechRiderStagePlotFamily
    {
        return match ($this) {
            self::DrumKit,
            self::DrumKitJazz,
            self::DrumKitDouble,
            self::DrumKitElectronic,
            self::KickDrum,
            self::SnareDrum,
            self::FloorTom,
            self::HiHat,
            self::CymbalStraight,
            self::CymbalBoom,
            self::DoublePedal,
            self::DrumPad,
            self::DrumStool,
            self::DrumRug,
            self::DrumShield => TechRiderStagePlotFamily::Drums,

            self::Congas,
            self::Bongos,
            self::Djembe,
            self::Cajon,
            self::Darbuka,
            self::Timbales,
            self::FrameDrum,
            self::Tambourine,
            self::Cowbell,
            self::PercussionTable,
            self::MarkTree,
            self::Gong,
            self::Timpani,
            self::Xylophone,
            self::Vibraphone => TechRiderStagePlotFamily::Percussion,

            self::ElectricGuitar,
            self::ElectricGuitarSingleCut,
            self::ElectricGuitarHollow,
            self::ElectricGuitarSlab,
            self::AcousticGuitar,
            self::ClassicalGuitar,
            self::PedalSteel,
            self::BassGuitar,
            self::BassGuitar5,
            self::AcousticBass,
            self::DoubleBass => TechRiderStagePlotFamily::Guitars,

            self::Violin,
            self::Viola,
            self::Cello,
            self::Harp,
            self::Banjo,
            self::Mandolin,
            self::Ukulele,
            self::Bouzouki,
            self::Oud,
            self::Sitar => TechRiderStagePlotFamily::Strings,

            self::Keyboard,
            self::KeyboardDouble,
            self::Synth,
            self::ElectricPiano,
            self::GrandPiano,
            self::UprightPiano,
            self::Organ,
            self::Accordion,
            self::KeyboardStand => TechRiderStagePlotFamily::Keys,

            self::Brass,
            self::Trumpet,
            self::Trombone,
            self::FrenchHorn,
            self::Tuba,
            self::SaxophoneAlto,
            self::SaxophoneTenor,
            self::SaxophoneBaritone,
            self::Clarinet,
            self::Flute,
            self::Oboe,
            self::Bassoon,
            self::Harmonica => TechRiderStagePlotFamily::Winds,

            self::GuitarAmp,
            self::GuitarStack,
            self::GuitarCombo,
            self::GuitarComboSmall,
            self::AcousticAmp,
            self::BassAmp,
            self::BassCombo,
            self::BassCab,
            self::KeyboardAmp,
            self::Pedalboard => TechRiderStagePlotFamily::Amps,

            self::DjDecks,
            self::DjController,
            self::Sampler,
            self::DrumMachine => TechRiderStagePlotFamily::Machines,

            self::VocalMic,
            self::InstrumentMic,
            self::DiBox,
            self::WedgeMonitor,
            self::InEarPack,
            self::MixingDesk,
            self::IoRack => TechRiderStagePlotFamily::Audio,

            self::ParCan,
            self::LightBar,
            self::Strobe => TechRiderStagePlotFamily::Lighting,

            self::PowerSocket,
            self::Riser,
            self::MusicStand,
            self::Laptop,
            self::PersonMarker => TechRiderStagePlotFamily::Other,
        };
    }

    public function category(): TechRiderStagePlotIconCategory
    {
        return $this->family()->category();
    }

    public function label(): string
    {
        return match ($this) {
            self::DrumKit => 'Batterie',
            self::DrumKitJazz => 'Batterie jazz 4 fûts',
            self::DrumKitDouble => 'Batterie double grosse caisse',
            self::DrumKitElectronic => 'Batterie électronique',
            self::KickDrum => 'Grosse caisse',
            self::SnareDrum => 'Caisse claire sur pied',
            self::FloorTom => 'Tom basse',
            self::HiHat => 'Charleston',
            self::CymbalStraight => 'Cymbale sur pied droit',
            self::CymbalBoom => 'Cymbale sur pied perche',
            self::DoublePedal => 'Double pédale',
            self::DrumPad => 'Pad électronique',
            self::DrumStool => 'Siège de batterie',
            self::DrumRug => 'Tapis de batterie',
            self::DrumShield => 'Paravent de batterie',
            self::Congas => 'Congas',
            self::Bongos => 'Bongos',
            self::Djembe => 'Djembé',
            self::Cajon => 'Cajón',
            self::Darbuka => 'Darbouka',
            self::Timbales => 'Timbales',
            self::FrameDrum => 'Tambour sur cadre',
            self::Tambourine => 'Tambourin',
            self::Cowbell => 'Cloche et wood-block',
            self::PercussionTable => 'Table de percussions',
            self::MarkTree => 'Carillon',
            self::Gong => 'Gong',
            self::Timpani => 'Timbales d\'orchestre',
            self::Xylophone => 'Xylophone',
            self::Vibraphone => 'Vibraphone',
            self::ElectricGuitar => 'Guitare électrique',
            self::ElectricGuitarSingleCut => 'Guitare électrique simple pan coupé',
            self::ElectricGuitarHollow => 'Guitare électrique demi-caisse',
            self::ElectricGuitarSlab => 'Guitare électrique corps plat',
            self::AcousticGuitar => 'Guitare acoustique',
            self::ClassicalGuitar => 'Guitare classique',
            self::PedalSteel => 'Pedal steel',
            self::BassGuitar => 'Basse',
            self::BassGuitar5 => 'Basse 5 cordes',
            self::AcousticBass => 'Basse acoustique',
            self::DoubleBass => 'Contrebasse',
            self::Violin => 'Violon',
            self::Viola => 'Alto',
            self::Cello => 'Violoncelle',
            self::Harp => 'Harpe',
            self::Banjo => 'Banjo',
            self::Mandolin => 'Mandoline',
            self::Ukulele => 'Ukulélé',
            self::Bouzouki => 'Bouzouki',
            self::Oud => 'Oud',
            self::Sitar => 'Sitar',
            self::Keyboard => 'Clavier',
            self::KeyboardDouble => 'Clavier double (stand 2 niveaux)',
            self::Synth => 'Synthétiseur',
            self::ElectricPiano => 'Piano électrique',
            self::GrandPiano => 'Piano à queue',
            self::UprightPiano => 'Piano droit',
            self::Organ => 'Orgue et cabine rotative',
            self::Accordion => 'Accordéon',
            self::KeyboardStand => 'Stand de clavier',
            self::Brass => 'Section cuivres',
            self::Trumpet => 'Trompette',
            self::Trombone => 'Trombone',
            self::FrenchHorn => 'Cor d\'harmonie',
            self::Tuba => 'Tuba',
            self::SaxophoneAlto => 'Saxophone alto',
            self::SaxophoneTenor => 'Saxophone ténor',
            self::SaxophoneBaritone => 'Saxophone baryton',
            self::Clarinet => 'Clarinette',
            self::Flute => 'Flûte traversière',
            self::Oboe => 'Hautbois',
            self::Bassoon => 'Basson',
            self::Harmonica => 'Harmonica',
            self::GuitarAmp => 'Ampli guitare',
            self::GuitarStack => 'Tête et deux baffles',
            self::GuitarCombo => 'Combo guitare 2 × 12',
            self::GuitarComboSmall => 'Combo guitare 1 × 12',
            self::AcousticAmp => 'Ampli acoustique',
            self::BassAmp => 'Ampli basse',
            self::BassCombo => 'Combo basse',
            self::BassCab => 'Baffle basse 4 × 10',
            self::KeyboardAmp => 'Ampli clavier',
            self::Pedalboard => 'Pédalier d\'effets',
            self::DjDecks => 'Platines DJ',
            self::DjController => 'Contrôleur DJ',
            self::Sampler => 'Sampler à pads',
            self::DrumMachine => 'Boîte à rythmes',
            self::VocalMic => 'Micro chant sur pied',
            self::InstrumentMic => 'Micro instrument',
            self::DiBox => 'Boîtier de direct',
            self::WedgeMonitor => 'Retour de scène',
            self::InEarPack => 'Pack in-ear',
            self::MixingDesk => 'Console',
            self::IoRack => 'Rack I/O',
            self::ParCan => 'Projecteur PAR',
            self::LightBar => 'Barre de LED',
            self::Strobe => 'Stroboscope',
            self::PowerSocket => 'Prise secteur 220v',
            self::Riser => 'Praticable',
            self::MusicStand => 'Pupitre',
            self::Laptop => 'Ordinateur portable',
            self::PersonMarker => 'Emplacement musicien',
        };
    }

    /**
     * Sized by the plot rather than by its model: it stores `width` and `depth`, is drawn from its
     * picture's nine slices, and gets grips for both in the Plan.
     */
    public function isResizable(): bool
    {
        return $this === self::Riser;
    }

    /** Lies on the floor, so it is drawn under every other element, whatever order they were placed in. */
    public function isFloor(): bool
    {
        return $this === self::Riser || $this === self::DrumRug;
    }
}
