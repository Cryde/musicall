<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What can be placed on a stage plot.
 *
 * An enum rather than a table: the icons ship with the application, so a table would mean a
 * fixture to keep in sync and a join to read something static. The value is the slug, and the
 * slug is also the filename, so there is one string to get right per icon.
 *
 * Declared family by family, in the catalogue's order. Adding one means adding a case, its name in
 * both reference catalogues, and rendering its model's pictures (see the README beside them);
 * TechRiderStagePlotIconArtworkTest and TechRiderStagePlotCatalogueNamesTest fail if one is missing.
 *
 * @phpstan-type StagePlotNumberProperty array{name: string, part: string|null, kind: 'number', default: float, unit: 'inch'|'cm', min: float, max: float, step: float}
 * @phpstan-type StagePlotChoiceProperty array{name: string, part: string|null, kind: 'choice', default: string|null, values: list<string>}
 * @phpstan-type StagePlotProperty StagePlotNumberProperty|StagePlotChoiceProperty
 */
enum TechRiderStagePlotIcon: string implements TranslatableInterface
{
    case DrumKit = 'drum_kit';
    case DrumKitJazz = 'drum_kit_jazz';
    case DrumKitDouble = 'drum_kit_double';
    case DrumKitElectronic = 'drum_kit_electronic';
    case KickDrum = 'kick_drum';
    case SnareDrum = 'snare_drum';
    case FloorTom = 'floor_tom';
    case TomStand = 'tom_stand';
    case HiHat = 'hi_hat';
    case CymbalStraight = 'cymbal_straight';
    case CymbalBoom = 'cymbal_boom';
    case OverheadMic = 'overhead_mic';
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
    case PaSpeaker = 'pa_speaker';
    case Subwoofer = 'subwoofer';
    case InEarPack = 'in_ear_pack';
    case MixingDesk = 'mixing_desk';
    case IoRack = 'io_rack';

    case ParCan = 'par_can';
    case LedPar = 'led_par';
    case LedParBarSet = 'led_par_bar_set';
    case LightBar = 'light_bar';
    case MovingHead = 'moving_head';
    case MovingHeadBar = 'moving_head_bar';
    case Blinder = 'blinder';
    case Strobe = 'strobe';
    case Followspot = 'followspot';
    case ProfileSpot = 'profile_spot';
    case Fresnel = 'fresnel';
    case LedWash = 'led_wash';
    case Pinspot = 'pinspot';
    case LedEffect = 'led_effect';
    case Laser = 'laser';
    case LedTube = 'led_tube';
    case Uplight = 'uplight';
    case SmokeMachine = 'smoke_machine';
    case Hazer = 'hazer';

    case PowerSocket = 'power_socket';
    case Riser = 'riser';
    case Table = 'table';
    case Chair = 'chair';
    case BarStool = 'bar_stool';
    case Sofa = 'sofa';
    case Armchair = 'armchair';
    case Rug = 'rug';
    case Backdrop = 'backdrop';
    case RollUpBanner = 'roll_up_banner';
    case FloorLamp = 'floor_lamp';
    case CrtTv = 'crt_tv';
    case FlatScreen = 'flat_screen';
    case StageFan = 'stage_fan';
    case MusicStand = 'music_stand';
    case Laptop = 'laptop';
    case LaptopAlone = 'laptop_alone';
    case PersonMarker = 'person_marker';

    /** Directory only, so the path is built in one place and the tests can check it. */
    public const string IMAGE_DIRECTORY = 'images/band_space/stage_plot';

    /** Every drum and cymbal size a plot stores is on the half inch (#1537). */
    private const float INCH_STEP = 0.5;

    /** Each version of the kick (#1528) and the rack toms it carries, which properties() sizes. */
    private const array KICK_VERSIONS = [
        'one_tom' => 1,
        'two_toms' => 2,
        'double_pedal' => 0,
        'double_pedal_one_tom' => 1,
        'double_pedal_two_toms' => 2,
    ];

    /** The heights a rack comes in beside its 12U (#1539), as its « Taille » names them. */
    private const array RACK_SIZES = ['2u', '4u', '6u', '8u'];

    /** The gear drawn on its own stand or table, which also comes alone (#1539). */
    private const string NO_STAND = 'no_stand';

    /** The heights a riser comes in (#1540), in centimetres. */
    private const array RISER_HEIGHTS = [20, 100];
    private const float RISER_HEIGHT_STEP = 20.0;

    /** #1537's finishes for a drum's shell. */
    private const array DRUM_FINISHES = [
        TechRiderStagePlotFinish::Black,
        TechRiderStagePlotFinish::White,
        TechRiderStagePlotFinish::Silver,
        TechRiderStagePlotFinish::Red,
        TechRiderStagePlotFinish::Blue,
        TechRiderStagePlotFinish::Green,
        TechRiderStagePlotFinish::NaturalWood,
        TechRiderStagePlotFinish::DarkWood,
    ];

    /** A lacquered guitar or bass body (#1540). */
    private const array BODY_FINISHES = [
        TechRiderStagePlotFinish::Black,
        TechRiderStagePlotFinish::White,
        TechRiderStagePlotFinish::Cream,
        TechRiderStagePlotFinish::Silver,
        TechRiderStagePlotFinish::Red,
        TechRiderStagePlotFinish::Blue,
        TechRiderStagePlotFinish::Green,
        TechRiderStagePlotFinish::NaturalWood,
        TechRiderStagePlotFinish::DarkWood,
    ];

    /** Tolex, fabric and leather (#1540): a plain colour, no metal and no wood. */
    private const array COVERING_FINISHES = [
        TechRiderStagePlotFinish::Black,
        TechRiderStagePlotFinish::White,
        TechRiderStagePlotFinish::Cream,
        TechRiderStagePlotFinish::Grey,
        TechRiderStagePlotFinish::Red,
        TechRiderStagePlotFinish::Blue,
        TechRiderStagePlotFinish::Green,
    ];

    /** A keyboard's or a synth's body (#1540). */
    private const array KEYBOARD_FINISHES = [
        TechRiderStagePlotFinish::Black,
        TechRiderStagePlotFinish::White,
        TechRiderStagePlotFinish::Cream,
        TechRiderStagePlotFinish::Grey,
        TechRiderStagePlotFinish::Silver,
        TechRiderStagePlotFinish::Red,
        TechRiderStagePlotFinish::Blue,
    ];

    private const array TOM_DIAMETERS = [6, 16];
    private const array TOM_DEPTHS = [5, 14];
    private const array CYMBAL_DIAMETERS = [6, 24];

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
    public function picturePath(TechRiderStagePlotPicture $picture, ?string $variant = null): string
    {
        return sprintf('/%s/%s/%s.%s', self::IMAGE_DIRECTORY, $picture->value, $this->modelName($variant), $picture->extension());
    }

    /**
     * The versions an element of this entry may come in, as its `variant` names them (#1528). An
     * element without one is the default model, which the list leaves out: one way to write each model.
     *
     * @return list<string>
     */
    public function variants(): array
    {
        return match ($this) {
            self::KickDrum => array_keys(self::KICK_VERSIONS),
            self::IoRack => self::RACK_SIZES,
            self::Sampler,
            self::DrumMachine,
            self::DjController,
            self::Synth,
            self::Keyboard => [self::NO_STAND],
            default => [],
        };
    }

    /** The variant a stored `variant` names, or null for the default model: what it does not come in draws as its default. */
    public function variantOf(mixed $variant): ?string
    {
        return in_array($variant, $this->variants(), true) ? $variant : null;
    }

    /** What its pictures and its manifest entry are named: the slug, followed by the variant for one. */
    public function modelName(?string $variant = null): string
    {
        return $variant === null ? $this->value : sprintf('%s.%s', $this->value, $variant);
    }

    /** A variant's name, from the reference catalogue like the entry's own. */
    public function transVariant(string $variant, TranslatorInterface $translator): string
    {
        return $translator->trans(match ([$this, $variant]) {
            [self::KickDrum, 'one_tom'] => 'tech_rider_stage_plot_icon.kick_drum.one_tom',
            [self::KickDrum, 'two_toms'] => 'tech_rider_stage_plot_icon.kick_drum.two_toms',
            [self::KickDrum, 'double_pedal'] => 'tech_rider_stage_plot_icon.kick_drum.double_pedal',
            [self::KickDrum, 'double_pedal_one_tom'] => 'tech_rider_stage_plot_icon.kick_drum.double_pedal_one_tom',
            [self::KickDrum, 'double_pedal_two_toms'] => 'tech_rider_stage_plot_icon.kick_drum.double_pedal_two_toms',
            [self::IoRack, '2u'] => 'tech_rider_stage_plot_icon.io_rack.2u',
            [self::IoRack, '4u'] => 'tech_rider_stage_plot_icon.io_rack.4u',
            [self::IoRack, '6u'] => 'tech_rider_stage_plot_icon.io_rack.6u',
            [self::IoRack, '8u'] => 'tech_rider_stage_plot_icon.io_rack.8u',
            [self::Sampler, self::NO_STAND] => 'tech_rider_stage_plot_icon.sampler.no_stand',
            [self::DrumMachine, self::NO_STAND] => 'tech_rider_stage_plot_icon.drum_machine.no_stand',
            [self::DjController, self::NO_STAND] => 'tech_rider_stage_plot_icon.dj_controller.no_stand',
            [self::Synth, self::NO_STAND] => 'tech_rider_stage_plot_icon.synth.no_stand',
            [self::Keyboard, self::NO_STAND] => 'tech_rider_stage_plot_icon.keyboard.no_stand',
            default => throw new \InvalidArgumentException(sprintf('%s does not come in %s', $this->value, $variant)),
        }, [], 'reference');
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
            self::TomStand,
            self::HiHat,
            self::CymbalStraight,
            self::CymbalBoom,
            self::OverheadMic,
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
            self::PaSpeaker,
            self::Subwoofer,
            self::InEarPack,
            self::MixingDesk,
            self::IoRack => TechRiderStagePlotFamily::Audio,

            self::ParCan,
            self::LedPar,
            self::LedParBarSet,
            self::LightBar,
            self::MovingHead,
            self::MovingHeadBar,
            self::Blinder,
            self::Strobe,
            self::Followspot,
            self::ProfileSpot,
            self::Fresnel,
            self::LedWash,
            self::Pinspot,
            self::LedEffect,
            self::Laser,
            self::LedTube,
            self::Uplight,
            self::SmokeMachine,
            self::Hazer => TechRiderStagePlotFamily::Lighting,

            self::PowerSocket,
            self::Riser,
            self::Table,
            self::Chair,
            self::BarStool,
            self::Sofa,
            self::Armchair,
            self::Rug,
            self::Backdrop,
            self::RollUpBanner,
            self::FloorLamp,
            self::CrtTv,
            self::FlatScreen,
            self::StageFan,
            self::MusicStand,
            self::Laptop,
            self::LaptopAlone,
            self::PersonMarker => TechRiderStagePlotFamily::Other,
        };
    }

    public function category(): TechRiderStagePlotIconCategory
    {
        return $this->family()->category();
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::DrumKit => 'tech_rider_stage_plot_icon.drum_kit',
            self::DrumKitJazz => 'tech_rider_stage_plot_icon.drum_kit_jazz',
            self::DrumKitDouble => 'tech_rider_stage_plot_icon.drum_kit_double',
            self::DrumKitElectronic => 'tech_rider_stage_plot_icon.drum_kit_electronic',
            self::KickDrum => 'tech_rider_stage_plot_icon.kick_drum',
            self::SnareDrum => 'tech_rider_stage_plot_icon.snare_drum',
            self::FloorTom => 'tech_rider_stage_plot_icon.floor_tom',
            self::TomStand => 'tech_rider_stage_plot_icon.tom_stand',
            self::HiHat => 'tech_rider_stage_plot_icon.hi_hat',
            self::CymbalStraight => 'tech_rider_stage_plot_icon.cymbal_straight',
            self::CymbalBoom => 'tech_rider_stage_plot_icon.cymbal_boom',
            self::OverheadMic => 'tech_rider_stage_plot_icon.overhead_mic',
            self::DoublePedal => 'tech_rider_stage_plot_icon.double_pedal',
            self::DrumPad => 'tech_rider_stage_plot_icon.drum_pad',
            self::DrumStool => 'tech_rider_stage_plot_icon.drum_stool',
            self::DrumRug => 'tech_rider_stage_plot_icon.drum_rug',
            self::DrumShield => 'tech_rider_stage_plot_icon.drum_shield',
            self::Congas => 'tech_rider_stage_plot_icon.congas',
            self::Bongos => 'tech_rider_stage_plot_icon.bongos',
            self::Djembe => 'tech_rider_stage_plot_icon.djembe',
            self::Cajon => 'tech_rider_stage_plot_icon.cajon',
            self::Darbuka => 'tech_rider_stage_plot_icon.darbuka',
            self::Timbales => 'tech_rider_stage_plot_icon.timbales',
            self::FrameDrum => 'tech_rider_stage_plot_icon.frame_drum',
            self::Tambourine => 'tech_rider_stage_plot_icon.tambourine',
            self::Cowbell => 'tech_rider_stage_plot_icon.cowbell',
            self::PercussionTable => 'tech_rider_stage_plot_icon.percussion_table',
            self::MarkTree => 'tech_rider_stage_plot_icon.mark_tree',
            self::Gong => 'tech_rider_stage_plot_icon.gong',
            self::Timpani => 'tech_rider_stage_plot_icon.timpani',
            self::Xylophone => 'tech_rider_stage_plot_icon.xylophone',
            self::Vibraphone => 'tech_rider_stage_plot_icon.vibraphone',
            self::ElectricGuitar => 'tech_rider_stage_plot_icon.electric_guitar',
            self::ElectricGuitarSingleCut => 'tech_rider_stage_plot_icon.electric_guitar_single_cut',
            self::ElectricGuitarHollow => 'tech_rider_stage_plot_icon.electric_guitar_hollow',
            self::ElectricGuitarSlab => 'tech_rider_stage_plot_icon.electric_guitar_slab',
            self::AcousticGuitar => 'tech_rider_stage_plot_icon.acoustic_guitar',
            self::ClassicalGuitar => 'tech_rider_stage_plot_icon.classical_guitar',
            self::PedalSteel => 'tech_rider_stage_plot_icon.pedal_steel',
            self::BassGuitar => 'tech_rider_stage_plot_icon.bass_guitar',
            self::BassGuitar5 => 'tech_rider_stage_plot_icon.bass_guitar_5',
            self::AcousticBass => 'tech_rider_stage_plot_icon.acoustic_bass',
            self::DoubleBass => 'tech_rider_stage_plot_icon.double_bass',
            self::Violin => 'tech_rider_stage_plot_icon.violin',
            self::Viola => 'tech_rider_stage_plot_icon.viola',
            self::Cello => 'tech_rider_stage_plot_icon.cello',
            self::Harp => 'tech_rider_stage_plot_icon.harp',
            self::Banjo => 'tech_rider_stage_plot_icon.banjo',
            self::Mandolin => 'tech_rider_stage_plot_icon.mandolin',
            self::Ukulele => 'tech_rider_stage_plot_icon.ukulele',
            self::Bouzouki => 'tech_rider_stage_plot_icon.bouzouki',
            self::Oud => 'tech_rider_stage_plot_icon.oud',
            self::Sitar => 'tech_rider_stage_plot_icon.sitar',
            self::Keyboard => 'tech_rider_stage_plot_icon.keyboard',
            self::KeyboardDouble => 'tech_rider_stage_plot_icon.keyboard_double',
            self::Synth => 'tech_rider_stage_plot_icon.synth',
            self::ElectricPiano => 'tech_rider_stage_plot_icon.electric_piano',
            self::GrandPiano => 'tech_rider_stage_plot_icon.grand_piano',
            self::UprightPiano => 'tech_rider_stage_plot_icon.upright_piano',
            self::Organ => 'tech_rider_stage_plot_icon.organ',
            self::Accordion => 'tech_rider_stage_plot_icon.accordion',
            self::KeyboardStand => 'tech_rider_stage_plot_icon.keyboard_stand',
            self::Brass => 'tech_rider_stage_plot_icon.brass',
            self::Trumpet => 'tech_rider_stage_plot_icon.trumpet',
            self::Trombone => 'tech_rider_stage_plot_icon.trombone',
            self::FrenchHorn => 'tech_rider_stage_plot_icon.french_horn',
            self::Tuba => 'tech_rider_stage_plot_icon.tuba',
            self::SaxophoneAlto => 'tech_rider_stage_plot_icon.saxophone_alto',
            self::SaxophoneTenor => 'tech_rider_stage_plot_icon.saxophone_tenor',
            self::SaxophoneBaritone => 'tech_rider_stage_plot_icon.saxophone_baritone',
            self::Clarinet => 'tech_rider_stage_plot_icon.clarinet',
            self::Flute => 'tech_rider_stage_plot_icon.flute',
            self::Oboe => 'tech_rider_stage_plot_icon.oboe',
            self::Bassoon => 'tech_rider_stage_plot_icon.bassoon',
            self::Harmonica => 'tech_rider_stage_plot_icon.harmonica',
            self::GuitarAmp => 'tech_rider_stage_plot_icon.guitar_amp',
            self::GuitarStack => 'tech_rider_stage_plot_icon.guitar_stack',
            self::GuitarCombo => 'tech_rider_stage_plot_icon.guitar_combo',
            self::GuitarComboSmall => 'tech_rider_stage_plot_icon.guitar_combo_small',
            self::AcousticAmp => 'tech_rider_stage_plot_icon.acoustic_amp',
            self::BassAmp => 'tech_rider_stage_plot_icon.bass_amp',
            self::BassCombo => 'tech_rider_stage_plot_icon.bass_combo',
            self::BassCab => 'tech_rider_stage_plot_icon.bass_cab',
            self::KeyboardAmp => 'tech_rider_stage_plot_icon.keyboard_amp',
            self::Pedalboard => 'tech_rider_stage_plot_icon.pedalboard',
            self::DjDecks => 'tech_rider_stage_plot_icon.dj_decks',
            self::DjController => 'tech_rider_stage_plot_icon.dj_controller',
            self::Sampler => 'tech_rider_stage_plot_icon.sampler',
            self::DrumMachine => 'tech_rider_stage_plot_icon.drum_machine',
            self::VocalMic => 'tech_rider_stage_plot_icon.vocal_mic',
            self::InstrumentMic => 'tech_rider_stage_plot_icon.instrument_mic',
            self::DiBox => 'tech_rider_stage_plot_icon.di_box',
            self::WedgeMonitor => 'tech_rider_stage_plot_icon.wedge_monitor',
            self::PaSpeaker => 'tech_rider_stage_plot_icon.pa_speaker',
            self::Subwoofer => 'tech_rider_stage_plot_icon.subwoofer',
            self::InEarPack => 'tech_rider_stage_plot_icon.in_ear_pack',
            self::MixingDesk => 'tech_rider_stage_plot_icon.mixing_desk',
            self::IoRack => 'tech_rider_stage_plot_icon.io_rack',
            self::ParCan => 'tech_rider_stage_plot_icon.par_can',
            self::LedPar => 'tech_rider_stage_plot_icon.led_par',
            self::LedParBarSet => 'tech_rider_stage_plot_icon.led_par_bar_set',
            self::LightBar => 'tech_rider_stage_plot_icon.light_bar',
            self::MovingHead => 'tech_rider_stage_plot_icon.moving_head',
            self::MovingHeadBar => 'tech_rider_stage_plot_icon.moving_head_bar',
            self::Blinder => 'tech_rider_stage_plot_icon.blinder',
            self::Strobe => 'tech_rider_stage_plot_icon.strobe',
            self::Followspot => 'tech_rider_stage_plot_icon.followspot',
            self::ProfileSpot => 'tech_rider_stage_plot_icon.profile_spot',
            self::Fresnel => 'tech_rider_stage_plot_icon.fresnel',
            self::LedWash => 'tech_rider_stage_plot_icon.led_wash',
            self::Pinspot => 'tech_rider_stage_plot_icon.pinspot',
            self::LedEffect => 'tech_rider_stage_plot_icon.led_effect',
            self::Laser => 'tech_rider_stage_plot_icon.laser',
            self::LedTube => 'tech_rider_stage_plot_icon.led_tube',
            self::Uplight => 'tech_rider_stage_plot_icon.uplight',
            self::SmokeMachine => 'tech_rider_stage_plot_icon.smoke_machine',
            self::Hazer => 'tech_rider_stage_plot_icon.hazer',
            self::PowerSocket => 'tech_rider_stage_plot_icon.power_socket',
            self::Riser => 'tech_rider_stage_plot_icon.riser',
            self::Table => 'tech_rider_stage_plot_icon.table',
            self::Chair => 'tech_rider_stage_plot_icon.chair',
            self::BarStool => 'tech_rider_stage_plot_icon.bar_stool',
            self::Sofa => 'tech_rider_stage_plot_icon.sofa',
            self::Armchair => 'tech_rider_stage_plot_icon.armchair',
            self::Rug => 'tech_rider_stage_plot_icon.rug',
            self::Backdrop => 'tech_rider_stage_plot_icon.backdrop',
            self::RollUpBanner => 'tech_rider_stage_plot_icon.roll_up_banner',
            self::FloorLamp => 'tech_rider_stage_plot_icon.floor_lamp',
            self::CrtTv => 'tech_rider_stage_plot_icon.crt_tv',
            self::FlatScreen => 'tech_rider_stage_plot_icon.flat_screen',
            self::StageFan => 'tech_rider_stage_plot_icon.stage_fan',
            self::MusicStand => 'tech_rider_stage_plot_icon.music_stand',
            self::Laptop => 'tech_rider_stage_plot_icon.laptop',
            self::LaptopAlone => 'tech_rider_stage_plot_icon.laptop_alone',
            self::PersonMarker => 'tech_rider_stage_plot_icon.person_marker',
        }, [], 'reference', $locale);
    }

    /**
     * The sides the plot sizes, `width` then `depth`, each from `min` to `max` metres; none for an
     * element its model sizes. A backdrop is sized in width only: its depth is its stands'.
     *
     * @return array<'width'|'depth', array{min: float, max: float}>
     */
    public function sizeRanges(): array
    {
        return match ($this) {
            self::Riser => ['width' => ['min' => 0.5, 'max' => 12.0], 'depth' => ['min' => 0.5, 'max' => 12.0]],
            self::DrumRug,
            self::Rug => ['width' => ['min' => 1.0, 'max' => 6.0], 'depth' => ['min' => 1.0, 'max' => 6.0]],
            self::Backdrop => ['width' => ['min' => 1.0, 'max' => 12.0]],
            default => [],
        };
    }

    /**
     * Sized by the plot rather than by its model: it stores the sides sizeRanges() names, is drawn
     * from its picture's nine slices, and gets a grip for each in the Plan.
     */
    public function isResizable(): bool
    {
        return $this->sizeRanges() !== [];
    }

    /** Lies on the floor, so it is drawn under every other element, whatever order they were placed in. */
    public function isFloor(): bool
    {
        return $this === self::Riser || $this === self::DrumRug || $this === self::Rug;
    }

    /**
     * What an element of a version may store in `props` (#1537), in the order « Propriétés » shows it.
     * Each default is the model as drawn before, so a plot saved before reads the same.
     *
     * @return list<StagePlotProperty>
     */
    public function properties(?string $variant = null): array
    {
        return match ($this) {
            self::KickDrum => [
                ...self::drumSize(null, 22, 18, [16, 28], [10, 24]),
                ...self::kickToms($variant),
                self::finish(self::DRUM_FINISHES),
            ],
            self::SnareDrum => [...self::drumSize(null, 14, 5.5, [10, 15], [3, 9]), self::finish(self::DRUM_FINISHES)],
            self::FloorTom => [...self::drumSize(null, 16, 16, [12, 20], [10, 20]), self::finish(self::DRUM_FINISHES)],
            self::TomStand => [...self::drumSize(null, 12, 8, self::TOM_DIAMETERS, self::TOM_DEPTHS), self::finish(self::DRUM_FINISHES)],
            self::HiHat => [self::inches('diameter', null, 14, [8, 16])],
            self::CymbalStraight => [self::cymbalType('crash'), self::inches('diameter', null, 18, self::CYMBAL_DIAMETERS)],
            self::CymbalBoom => [self::cymbalType('ride'), self::inches('diameter', null, 20, self::CYMBAL_DIAMETERS)],

            // A guitar, an amp or a keyboard leaves out the finish its model already wears: none is that look.
            self::ElectricGuitar,
            self::ElectricGuitarSingleCut => [self::finish(self::BODY_FINISHES)],
            self::ElectricGuitarHollow => [self::finish(self::BODY_FINISHES, own: TechRiderStagePlotFinish::Red)],
            self::ElectricGuitarSlab => [self::finish(self::BODY_FINISHES, own: TechRiderStagePlotFinish::Blue)],
            self::BassGuitar => [self::finish(self::BODY_FINISHES, own: TechRiderStagePlotFinish::Black)],
            self::BassGuitar5 => [self::finish(self::BODY_FINISHES, own: TechRiderStagePlotFinish::NaturalWood)],
            self::GuitarAmp,
            self::GuitarStack,
            self::GuitarCombo,
            self::BassAmp,
            self::BassCombo,
            self::BassCab,
            self::KeyboardAmp,
            self::ElectricPiano => [self::finish(self::COVERING_FINISHES, own: TechRiderStagePlotFinish::Black)],
            self::GuitarComboSmall => [self::finish(self::COVERING_FINISHES, own: TechRiderStagePlotFinish::Cream)],
            self::Keyboard => [self::finish(self::KEYBOARD_FINISHES, own: TechRiderStagePlotFinish::Red)],
            self::Synth => [self::finish(self::KEYBOARD_FINISHES, own: TechRiderStagePlotFinish::Black)],
            self::Sofa,
            self::Armchair,
            self::Rug,
            self::Backdrop,
            self::RollUpBanner,
            self::FloorLamp => [self::finish(self::COVERING_FINISHES)],

            // Every light but the strobe, which flashes white, and the fog machines, which light nothing.
            self::ParCan,
            self::LedPar,
            self::LedParBarSet,
            self::LightBar,
            self::MovingHead,
            self::MovingHeadBar,
            self::Blinder,
            self::Followspot,
            self::ProfileSpot,
            self::Fresnel,
            self::LedWash,
            self::Pinspot,
            self::LedEffect,
            self::Laser,
            self::LedTube,
            self::Uplight => [self::beamColour()],

            // 40 cm, the height every riser stood at before.
            self::Riser => [self::number('height', null, 40, self::RISER_HEIGHTS, 'cm', self::RISER_HEIGHT_STEP)],
            default => [],
        };
    }

    /**
     * The rack toms a kick carries in a version: a 12" × 8", or a 10" × 7" and a 12" × 8".
     *
     * @return list<StagePlotNumberProperty>
     */
    private static function kickToms(?string $variant): array
    {
        return match (self::KICK_VERSIONS[$variant ?? ''] ?? 0) {
            1 => self::drumSize('tom_1', 12, 8, self::TOM_DIAMETERS, self::TOM_DEPTHS),
            2 => [
                ...self::drumSize('tom_1', 10, 7, self::TOM_DIAMETERS, self::TOM_DEPTHS),
                ...self::drumSize('tom_2', 12, 8, self::TOM_DIAMETERS, self::TOM_DEPTHS),
            ],
            default => [],
        };
    }

    /**
     * A drum's diameter then its depth, named after its part when it is not the element itself.
     *
     * @param array{int|float, int|float} $diameters
     * @param array{int|float, int|float} $depths
     *
     * @return list<StagePlotNumberProperty>
     */
    private static function drumSize(?string $part, int|float $diameter, int|float $depth, array $diameters, array $depths): array
    {
        $prefix = $part === null ? '' : $part . '_';

        return [
            self::inches($prefix . 'diameter', $part, $diameter, $diameters),
            self::inches($prefix . 'depth', $part, $depth, $depths),
        ];
    }

    /**
     * @param array{int|float, int|float} $range
     *
     * @return StagePlotNumberProperty
     */
    private static function inches(string $name, ?string $part, int|float $default, array $range): array
    {
        return self::number($name, $part, $default, $range, 'inch', self::INCH_STEP);
    }

    /**
     * @param array{int|float, int|float} $range
     * @param 'inch'|'cm'                 $unit
     *
     * @return StagePlotNumberProperty
     */
    private static function number(string $name, ?string $part, int|float $default, array $range, string $unit, float $step): array
    {
        return [
            'name' => $name,
            'part' => $part,
            'kind' => 'number',
            'default' => (float) $default,
            'unit' => $unit,
            'min' => (float) $range[0],
            'max' => (float) $range[1],
            'step' => $step,
        ];
    }

    /** @return StagePlotChoiceProperty */
    private static function cymbalType(string $default): array
    {
        return ['name' => 'type', 'part' => null, 'kind' => 'choice', 'default' => $default, 'values' => ['crash', 'ride', 'china', 'splash']];
    }

    /**
     * « Finition », the gear's own colour: none is the model's, so `own`, the finish it already
     * wears, is left out (#1540).
     *
     * @param list<TechRiderStagePlotFinish> $finishes
     *
     * @return StagePlotChoiceProperty
     */
    private static function finish(array $finishes, ?TechRiderStagePlotFinish $own = null): array
    {
        $offered = array_values(array_filter($finishes, static fn (TechRiderStagePlotFinish $finish): bool => $finish !== $own));

        return [
            'name' => 'finish',
            'part' => null,
            'kind' => 'choice',
            'default' => null,
            'values' => array_map(static fn (TechRiderStagePlotFinish $finish): string => $finish->value, $offered),
        ];
    }

    /**
     * « Couleur du faisceau » (#1540): none shines in « Couleur sur le plan », else a warm white.
     *
     * @return StagePlotChoiceProperty
     */
    private static function beamColour(): array
    {
        return ['name' => 'beam_colour', 'part' => null, 'kind' => 'choice', 'default' => null, 'values' => TechRiderStagePlotBeamColour::values()];
    }
}
