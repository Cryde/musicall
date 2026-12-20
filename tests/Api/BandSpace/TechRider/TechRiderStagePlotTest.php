<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\TechRiderItemType;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use DateTime;
use App\Tests\Factory\BandSpace\BandSpaceActivityFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\TechRider\TechRiderStagePlot;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A stage plot is raw JSON from a canvas editor, so most of this file is the boundary: every
 * number is something a dragging bug could put out of range, and the document is read back by an
 * export that cannot ask questions about it.
 */
#[ResetDatabase]
class TechRiderStagePlotTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array HEADERS = [
        'CONTENT_TYPE' => 'application/ld+json',
        'HTTP_ACCEPT' => 'application/ld+json',
    ];

    public function test_saving_a_plot_stores_it_and_returns_it_on_the_item(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 8.4],
            'elements' => [
                [
                    'id' => 'el-1',
                    'icon' => 'riser',
                    'x' => 0.5,
                    'y' => 0.25,
                    'rotation' => 0,
                    'label' => 'Praticable batterie',
                    'colour' => null,
                    'width' => 2.4,
                    'depth' => 2.0,
                    'label_side' => 'above',
                ],
                [
                    'id' => 'el-2',
                    'icon' => 'drum_kit',
                    'x' => 0.5,
                    'y' => 0.25,
                    'rotation' => 0,
                    'label' => 'Batterie',
                    'colour' => null,
                    'label_side' => 'below',
                ],
                [
                    'id' => 'el-3',
                    'icon' => 'wedge_monitor',
                    'x' => 0.1,
                    'y' => 0.9,
                    'rotation' => 270,
                    'label' => 'Retour côté jardin',
                    'colour' => 'cyan',
                    'label_side' => 'right',
                ],
            ],
            'legend' => [['icon' => 'wedge_monitor', 'label' => 'Retours']],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            // The plot comes back as the item's content, byte for byte what was sent.
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);

        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /**
     * A plot saved before #1463 has no stage width and sizes its elements by `scale`. It still
     * saves, and comes back exactly as sent: the PDF reads it as 8 m wide and its riser as a square.
     */
    public function test_a_plot_saved_before_real_scale_is_accepted_as_sent(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.78],
            'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.3, 'scale' => 4.0, 'rotation' => 0, 'label' => null, 'colour' => null],
                ['id' => 'el-2', 'icon' => 'guitar_amp', 'x' => 0.2, 'y' => 0.3, 'scale' => 0.75, 'rotation' => 0, 'label' => 'Ampli', 'colour' => 'red'],
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** Clearing the plot without deleting the item. */
    public function test_a_null_plot_clears_it(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $item->content = ['version' => 1, 'elements' => []];
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->put($user, $bandSpace, $rider, $item, ['plot' => null]);

        $this->assertResponseIsSuccessful();
        $this->assertNull(
            self::getContainer()->get(TechRiderItemRepository::class)
                ->findOneByIdAndRider((string) $item->id, $rider)?->content,
        );
    }

    public function test_an_empty_element_list_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [], 'legend' => []],
        ]);

        $this->assertResponseIsSuccessful();
    }

    /**
     * Coordinates are fractions of the stage box, so anything outside 0..1 is off the stage. Both
     * ends are covered because a clamp bug usually breaks only one.
     */
    #[DataProvider('outOfRangeCoordinates')]
    public function test_a_coordinate_outside_the_stage_is_refused(string $axis, float $value): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $element = ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5];
        $element[$axis] = $value;

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [$element]],
        ]);

        $this->assertViolation(
            "plot.elements[0].$axis",
            'La position doit être comprise entre 0 et 1',
        );
    }

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function outOfRangeCoordinates(): iterable
    {
        yield 'x just below the stage' => ['x', -0.01];
        yield 'x just past the stage' => ['x', 1.01];
        yield 'y just below the stage' => ['y', -0.01];
        yield 'y just past the stage' => ['y', 1.01];
    }

    /** Still checked: a plot saved before #1463 sizes its elements by `scale`, and a riser falls back on it. */
    public function test_a_scale_outside_the_range_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'scale' => 8.0],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].scale', 'La taille doit être comprise entre 0.25 et 4');
    }

    #[DataProvider('outOfRangeStageWidths')]
    public function test_a_stage_width_outside_the_range_is_refused(mixed $width): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $width], 'elements' => []],
        ]);

        $this->assertViolation('plot.stage.width', 'La largeur de scène doit être comprise entre 2 et 40 m');
    }

    /** @return iterable<string, array{mixed}> */
    public static function outOfRangeStageWidths(): iterable
    {
        yield 'narrower than a bar stage' => [1.9];
        yield 'wider than a festival' => [40.1];
        yield 'not a number' => ['wide'];
        // One mistake, one violation: out of range is all that is said of it.
        yield 'wider than a festival and off the step' => [40.05];
    }

    /** The editor steps every size by SIZE_STEP, so only a hand-made PUT can send another width. */
    #[DataProvider('offStepStageWidths')]
    public function test_a_stage_width_off_the_step_is_refused(float $width): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $width], 'elements' => []],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.stage.width',
                    'message' => 'Cette dimension doit être un multiple de 0.1 m',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.stage.width: Cette dimension doit être un multiple de 0.1 m',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.stage.width: Cette dimension doit être un multiple de 0.1 m',
        ]);
    }

    /** @return iterable<string, array{float}> */
    public static function offStepStageWidths(): iterable
    {
        yield 'to the centimetre' => [8.45];
        yield 'just off a step' => [8.4001];
    }

    #[DataProvider('acceptedStageWidths')]
    public function test_a_stage_width_within_the_range_is_accepted(int|float $width): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $width], 'elements' => []],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            // A stage with nothing on it is still an empty plot.
            'is_empty' => true,
            'title' => 'Plan de scène',
            'content' => ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $width], 'elements' => []],
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** @return iterable<string, array{int|float}> */
    public static function acceptedStageWidths(): iterable
    {
        yield 'the narrowest' => [2];
        yield 'a club stage' => [8.4];
        // 22.999999999999996 steps in binary: the step check allows for it.
        yield 'a step binary cannot divide exactly' => [2.3];
        yield 'the widest' => [40];
    }

    #[DataProvider('outOfRangeRiserSizes')]
    public function test_a_riser_size_outside_the_range_is_refused(string $side, float $size): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'width' => 2.0, 'depth' => 2.0, $side => $size],
            ]],
        ]);

        $this->assertViolation("plot.elements[0].$side", 'La taille de « Praticable » doit être comprise entre 0.5 et 12 m');
    }

    /** @return iterable<string, array{string, float}> */
    public static function outOfRangeRiserSizes(): iterable
    {
        yield 'too narrow' => ['width', 0.4];
        yield 'too wide' => ['width', 12.1];
        yield 'too shallow' => ['depth', 0.4];
        yield 'too deep' => ['depth', 12.1];
        yield 'too deep and off the step' => ['depth', 12.05];
    }

    #[DataProvider('riserSides')]
    public function test_a_riser_size_off_the_step_is_refused(string $side): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'width' => 2.0, 'depth' => 2.0, $side => 2.37],
            ]],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => "plot.elements[0].$side",
                    'message' => 'Cette dimension doit être un multiple de 0.1 m',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => "plot.elements[0].$side: Cette dimension doit être un multiple de 0.1 m",
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => "plot.elements[0].$side: Cette dimension doit être un multiple de 0.1 m",
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function riserSides(): iterable
    {
        yield 'width' => ['width'];
        yield 'depth' => ['depth'];
    }

    #[DataProvider('acceptedRiserSizes')]
    public function test_an_accepted_riser_size_is_stored(int|float $width, int|float $depth): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'width' => $width, 'depth' => $depth],
            ]],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'width' => $width, 'depth' => $depth],
            ]],
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** @return iterable<string, array{int|float, int|float}> */
    public static function acceptedRiserSizes(): iterable
    {
        yield 'either end of the range' => [0.5, 12];
        // 6.999999999999999 and 23.999999999999996 steps in binary: both on the step.
        yield 'steps binary cannot divide exactly' => [0.7, 2.4];
    }

    /**
     * @param array<string, float> $size
     */
    #[DataProvider('outOfRangeElementSizes')]
    public function test_a_size_outside_the_range_of_its_element_is_refused(string $icon, array $size, string $side, string $message): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => $icon, 'x' => 0.5, 'y' => 0.5, ...$size],
            ]],
        ]);

        $this->assertViolation("plot.elements[0].$side", $message);
    }

    /** @return iterable<string, array{string, array<string, float>, string, string}> */
    public static function outOfRangeElementSizes(): iterable
    {
        $drumRug = 'La taille de « Tapis de batterie » doit être comprise entre 1 et 6 m';
        $rug = 'La taille de « Tapis » doit être comprise entre 1 et 6 m';
        $backdrop = 'La taille de « Toile de fond » doit être comprise entre 1 et 12 m';

        yield 'a drum rug too narrow' => ['drum_rug', ['width' => 0.9, 'depth' => 1.8], 'width', $drumRug];
        yield 'a drum rug too wide' => ['drum_rug', ['width' => 6.1, 'depth' => 1.8], 'width', $drumRug];
        yield 'a drum rug too shallow' => ['drum_rug', ['width' => 2.0, 'depth' => 0.9], 'depth', $drumRug];
        yield 'a rug too narrow' => ['rug', ['width' => 0.9, 'depth' => 1.4], 'width', $rug];
        // A riser may be 12 m wide, a rug may not.
        yield 'a rug as wide as the widest riser' => ['rug', ['width' => 12.0, 'depth' => 1.4], 'width', $rug];
        yield 'a rug too deep' => ['rug', ['width' => 2.0, 'depth' => 6.1], 'depth', $rug];
        yield 'a backdrop too narrow' => ['backdrop', ['width' => 0.9], 'width', $backdrop];
        yield 'a backdrop too wide' => ['backdrop', ['width' => 12.1], 'width', $backdrop];
    }

    /**
     * @param array<string, float> $size
     */
    #[DataProvider('sizedFloorAndDecor')]
    public function test_a_resizable_element_keeps_the_size_it_was_saved_with(string $icon, array $size): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $element = ['id' => 'el-1', 'icon' => $icon, 'x' => 0.5, 'y' => 0.5, ...$size];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => [$element]]]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => ['version' => 1, 'elements' => [$element]],
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** @return iterable<string, array{string, array<string, float>}> */
    public static function sizedFloorAndDecor(): iterable
    {
        yield 'a drum rug' => ['drum_rug', ['width' => 3.0, 'depth' => 2.5]];
        yield 'a rug at either end of its range' => ['rug', ['width' => 1.0, 'depth' => 6.0]];
        yield 'a backdrop, sized along its width only' => ['backdrop', ['width' => 12.0]];
        // A drum rug saved before it could be sized reads as its model, 2 by 1.8 m.
        yield 'a drum rug without a size' => ['drum_rug', []];
    }

    /** A backdrop's depth is its stands', so a depth on it would be stored and never drawn. */
    public function test_a_depth_on_a_backdrop_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'backdrop', 'x' => 0.5, 'y' => 0.5, 'width' => 4.0, 'depth' => 1.0],
            ]],
        ]);

        $this->assertViolation('plot.elements[0]', 'Champ inconnu dans le plan de scène');
    }

    /** Every other element has its model's real size, so a size on it would be stored and never drawn. */
    public function test_a_size_on_an_element_other_than_a_riser_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'width' => 2.0],
            ]],
        ]);

        $this->assertViolation('plot.elements[0]', 'Champ inconnu dans le plan de scène');
    }

    /**
     * A kick drum comes in versions (#1528), each element naming its own; one that names none is the
     * default model, as every plot saved before, and comes back without the key.
     */
    public function test_a_kick_drum_with_a_double_pedal_and_two_toms_is_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.6, 'width' => 8.0],
            'elements' => [
                ['id' => 'el-1', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.3, 'rotation' => 0, 'label' => 'Grosse caisse', 'colour' => null, 'variant' => 'double_pedal_two_toms'],
                ['id' => 'el-2', 'icon' => 'kick_drum', 'x' => 0.3, 'y' => 0.3, 'rotation' => 0, 'label' => 'Grosse caisse 2', 'colour' => null],
                ['id' => 'el-3', 'icon' => 'tom_stand', 'x' => 0.6, 'y' => 0.3, 'rotation' => 0, 'label' => 'Tom sur pied', 'colour' => null],
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /** Only a version its entry lists: anything else would be stored and drawn as the default model. */
    #[DataProvider('unknownKickVariants')]
    public function test_a_variant_the_kick_drum_does_not_come_in_is_refused(mixed $variant): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.5, 'variant' => $variant],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].variant', '« Grosse caisse » n\'existe pas dans cette version');
    }

    /** @return iterable<string, array{mixed}> */
    public static function unknownKickVariants(): iterable
    {
        yield 'an unknown version' => ['three_toms'];
        // The default model is the one without the key, so it is written one way only.
        yield 'the default named' => ['single_pedal'];
        yield 'null' => [null];
        yield 'not a string' => [2];
        yield 'a list' => [['double_pedal']];
    }

    public function test_a_variant_on_an_entry_in_one_version_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'variant' => 'double_pedal'],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].variant', '« Batterie » n\'existe pas dans cette version');
    }

    /**
     * A rack in each of its heights and gear without its stand (#1539), each element naming its version:
     * a laptop on a 6U rack on a table reads back as it was placed.
     */
    public function test_every_rack_size_and_gear_without_its_stand_is_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $element = static fn (string $id, string $icon, float $x, string $label, ?string $variant): array => [
            'id' => $id, 'icon' => $icon, 'x' => $x, 'y' => 0.5, 'rotation' => 0, 'label' => $label, 'colour' => null,
            ...($variant === null ? [] : ['variant' => $variant]),
        ];
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.6, 'width' => 8.0],
            'elements' => [
                $element('el-1', 'table', 0.1, 'Table', null),
                $element('el-2', 'io_rack', 0.1, 'Rack I/O 6U', '6u'),
                $element('el-3', 'laptop_alone', 0.1, 'Ordinateur portable seul', null),
                $element('el-4', 'io_rack', 0.2, 'Rack I/O 2U', '2u'),
                $element('el-5', 'io_rack', 0.3, 'Rack I/O 4U', '4u'),
                $element('el-6', 'io_rack', 0.4, 'Rack I/O 8U', '8u'),
                $element('el-7', 'sampler', 0.5, 'Sampler à pads', 'no_stand'),
                $element('el-8', 'drum_machine', 0.6, 'Boîte à rythmes', 'no_stand'),
                $element('el-9', 'dj_controller', 0.7, 'Contrôleur DJ', 'no_stand'),
                $element('el-10', 'synth', 0.8, 'Synthétiseur', 'no_stand'),
                $element('el-11', 'keyboard', 0.9, 'Clavier', 'no_stand'),
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /** A version of another entry, or the default named, would be stored and drawn as the default model. */
    #[DataProvider('versionsNotOffered')]
    public function test_a_version_its_entry_does_not_come_in_is_refused(string $icon, string $variant, string $message): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => $icon, 'x' => 0.5, 'y' => 0.5, 'variant' => $variant],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].variant', $message);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function versionsNotOffered(): iterable
    {
        yield 'an unknown rack size' => ['io_rack', '10u', '« Rack I/O » n\'existe pas dans cette version'];
        yield 'the default rack size named' => ['io_rack', '12u', '« Rack I/O » n\'existe pas dans cette version'];
        yield 'a rack without its stand' => ['io_rack', 'no_stand', '« Rack I/O » n\'existe pas dans cette version'];
        yield 'a synth on its stand named' => ['synth', 'on_stand', '« Synthétiseur » n\'existe pas dans cette version'];
        yield 'a rack size on a keyboard' => ['keyboard', '2u', '« Clavier » n\'existe pas dans cette version'];
        yield 'a stand without a stand' => ['keyboard_stand', 'no_stand', '« Stand de clavier » n\'existe pas dans cette version'];
    }

    /**
     * An element's properties (#1537): only what differs from each default is stored, under `props`,
     * and comes back as sent. A kick's toms are sized by part, its finish dresses them all.
     */
    public function test_a_kick_drum_with_its_sizes_two_toms_and_a_finish_is_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 8.0],
            'elements' => [
                [
                    'id' => 'el-1', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.3, 'rotation' => 0, 'label' => 'Grosse caisse', 'colour' => null,
                    'variant' => 'double_pedal_two_toms',
                    'props' => ['depth' => 16, 'diameter' => 20, 'finish' => 'natural_wood', 'tom_1_depth' => 6.5, 'tom_2_diameter' => 13],
                ],
                ['id' => 'el-2', 'icon' => 'snare_drum', 'x' => 0.6, 'y' => 0.4, 'rotation' => 0, 'label' => 'Caisse claire', 'colour' => 'red', 'props' => ['depth' => 6.5]],
                ['id' => 'el-3', 'icon' => 'cymbal_boom', 'x' => 0.7, 'y' => 0.3, 'rotation' => 0, 'label' => 'China', 'colour' => null, 'props' => ['diameter' => 18, 'type' => 'china']],
                // Without `props`, as every plot saved before: each property reads as its default.
                ['id' => 'el-4', 'icon' => 'floor_tom', 'x' => 0.4, 'y' => 0.4, 'rotation' => 0, 'label' => 'Tom basse', 'colour' => null],
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /**
     * #1540: a riser's height in centimetres, a guitar's and an amp's finish, a sofa's, and a light's
     * own beam colour beside its « Couleur sur le plan », each stored under `props` and read back as sent.
     */
    public function test_a_riser_60_cm_high_gear_in_its_finish_and_a_light_with_its_beam_colour_are_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 8.0],
            'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.3, 'rotation' => 0, 'label' => 'Praticable', 'colour' => null, 'width' => 2.5, 'depth' => 1.5, 'props' => ['height' => 60]],
                ['id' => 'el-2', 'icon' => 'electric_guitar', 'x' => 0.3, 'y' => 0.6, 'rotation' => 0, 'label' => 'Guitare', 'colour' => null, 'props' => ['finish' => 'white']],
                ['id' => 'el-3', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.2, 'rotation' => 0, 'label' => 'Ampli', 'colour' => 'orange', 'props' => ['finish' => 'red']],
                ['id' => 'el-4', 'icon' => 'par_can', 'x' => 0.8, 'y' => 0.9, 'rotation' => 180, 'label' => 'PAR', 'colour' => 'green', 'props' => ['beam_colour' => 'blue']],
                ['id' => 'el-5', 'icon' => 'sofa', 'x' => 0.8, 'y' => 0.2, 'rotation' => 0, 'label' => 'Canapé', 'colour' => 'purple', 'props' => ['finish' => 'grey']],
                // Without `props`, as every riser saved before: 40 cm high.
                ['id' => 'el-6', 'icon' => 'riser', 'x' => 0.2, 'y' => 0.3, 'rotation' => 0, 'label' => 'Praticable', 'colour' => null, 'width' => 2.0, 'depth' => 2.0],
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /** `{}` and `[]` decode alike in PHP, so an empty map is accepted and read back as an empty list. */
    public function test_an_empty_map_of_properties_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $element = ['id' => 'el-1', 'icon' => 'snare_drum', 'x' => 0.5, 'y' => 0.5, 'rotation' => 0, 'label' => 'Caisse claire', 'colour' => null];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => [[...$element, 'props' => new \stdClass()]]]]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => ['version' => 1, 'elements' => [[...$element, 'props' => []]]],
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * Each property is checked against the schema of the element's version, the refusal naming it.
     *
     * @param array<string, mixed> $element
     */
    #[DataProvider('refusedProperties')]
    public function test_a_property_its_version_does_not_accept_is_refused(array $element, string $path, string $message): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [['id' => 'el-1', 'x' => 0.5, 'y' => 0.5, ...$element]]],
        ]);

        $this->assertViolation("plot.elements[0].$path", $message);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function refusedProperties(): iterable
    {
        $noSuchProperty = '« Grosse caisse » n\'a pas cette propriété';

        yield 'an unknown property' => [['icon' => 'kick_drum', 'props' => ['colour_code' => 'red']], 'props.colour_code', $noSuchProperty];
        yield 'a diameter out of range' => [['icon' => 'kick_drum', 'props' => ['diameter' => 30]], 'props.diameter', 'Cette valeur doit être comprise entre 16 et 28'];
        yield 'a tom too small' => [['icon' => 'kick_drum', 'variant' => 'one_tom', 'props' => ['tom_1_diameter' => 5.5]], 'props.tom_1_diameter', 'Cette valeur doit être comprise entre 6 et 16'];
        yield 'a depth off its step' => [['icon' => 'snare_drum', 'props' => ['depth' => 5.25]], 'props.depth', 'Cette valeur doit être un multiple de 0.5'];
        yield 'a size that is not a number' => [['icon' => 'floor_tom', 'props' => ['diameter' => '16']], 'props.diameter', 'Cette valeur doit être comprise entre 12 et 20'];
        yield 'an unknown finish' => [['icon' => 'kick_drum', 'props' => ['finish' => 'gold_sparkle']], 'props.finish', 'Cette valeur n\'est pas proposée'];
        // No value is the model's own colour: the key is left out, never written as null.
        yield 'a finish written as null' => [['icon' => 'tom_stand', 'props' => ['finish' => null]], 'props.finish', 'Cette valeur n\'est pas proposée'];
        yield 'an unknown cymbal type' => [['icon' => 'cymbal_straight', 'props' => ['type' => 'gong']], 'props.type', 'Cette valeur n\'est pas proposée'];
        yield 'a second tom on a kick with one' => [['icon' => 'kick_drum', 'variant' => 'double_pedal_one_tom', 'props' => ['tom_2_diameter' => 12]], 'props.tom_2_diameter', $noSuchProperty];
        yield 'a tom on a kick without any' => [['icon' => 'kick_drum', 'props' => ['tom_1_diameter' => 12]], 'props.tom_1_diameter', $noSuchProperty];
        yield 'a finish on a cymbal' => [['icon' => 'hi_hat', 'props' => ['finish' => 'black']], 'props.finish', '« Charleston » n\'a pas cette propriété'];
        yield 'props on an entry without properties' => [['icon' => 'drum_kit', 'props' => ['diameter' => 22]], 'props.diameter', '« Batterie » n\'a pas cette propriété'];
        yield 'props as a list' => [['icon' => 'kick_drum', 'props' => [22, 18]], 'props', 'Cette entrée est mal formée'];
        yield 'props as a string' => [['icon' => 'kick_drum', 'props' => 'diameter=22'], 'props', 'Cette entrée est mal formée'];

        // #1540: a riser's height, a finish per entry, a light's beam colour.
        yield 'a riser height off its step' => [['icon' => 'riser', 'props' => ['height' => 50]], 'props.height', 'Cette valeur doit être un multiple de 20'];
        yield 'a riser too high' => [['icon' => 'riser', 'props' => ['height' => 120]], 'props.height', 'Cette valeur doit être comprise entre 20 et 100'];
        yield 'a riser too low' => [['icon' => 'riser', 'props' => ['height' => 0]], 'props.height', 'Cette valeur doit être comprise entre 20 et 100'];
        yield 'the red a semi-hollow already wears' => [['icon' => 'electric_guitar_hollow', 'props' => ['finish' => 'red']], 'props.finish', 'Cette valeur n\'est pas proposée'];
        yield 'the cream a small combo already wears' => [['icon' => 'guitar_combo_small', 'props' => ['finish' => 'cream']], 'props.finish', 'Cette valeur n\'est pas proposée'];
        yield 'a wood an amp is not covered in' => [['icon' => 'guitar_amp', 'props' => ['finish' => 'natural_wood']], 'props.finish', 'Cette valeur n\'est pas proposée'];
        yield 'grey on a drum' => [['icon' => 'snare_drum', 'props' => ['finish' => 'grey']], 'props.finish', 'Cette valeur n\'est pas proposée'];
        yield 'an unknown beam colour' => [['icon' => 'par_can', 'props' => ['beam_colour' => 'ultraviolet']], 'props.beam_colour', 'Cette valeur n\'est pas proposée'];
        yield 'a beam colour on the strobe' => [['icon' => 'strobe', 'props' => ['beam_colour' => 'blue']], 'props.beam_colour', '« Stroboscope » n\'a pas cette propriété'];
        yield 'a finish on a light' => [['icon' => 'par_can', 'props' => ['finish' => 'black']], 'props.finish', '« Projecteur PAR » n\'a pas cette propriété'];
        yield 'a finish on the musician, whose colour is a code' => [['icon' => 'person_marker', 'props' => ['finish' => 'red']], 'props.finish', '« Emplacement musicien » n\'a pas cette propriété'];
    }

    /** A version the kick does not come in is the one mistake reported, not the toms its properties name. */
    public function test_properties_of_a_refused_version_are_not_reported_as_well(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.5, 'variant' => 'three_toms', 'props' => ['tom_3_diameter' => 12]],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].variant', '« Grosse caisse » n\'existe pas dans cette version');
    }

    /**
     * A locked element (#1535) stays where it is in the editor: the key comes back as sent, and an
     * element without it is not locked, as every plot saved before.
     */
    public function test_a_locked_element_is_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 6.0],
            'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.2625, 'rotation' => 0, 'label' => 'Praticable batterie', 'colour' => null, 'width' => 2.0, 'depth' => 2.0, 'locked' => true],
                ['id' => 'el-2', 'icon' => 'kick_drum', 'x' => 0.5167, 'y' => 0.2625, 'rotation' => 0, 'label' => 'Grosse caisse', 'colour' => null],
            ],
            'legend' => [],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /** A boolean only: anything else would be read as locked by one client and not by another. */
    #[DataProvider('lockedValuesNotBoolean')]
    public function test_a_locked_value_that_is_not_a_boolean_is_refused(mixed $locked): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'locked' => $locked],
            ]],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.elements[0].locked',
                    'message' => 'Cette entrée est mal formée',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.elements[0].locked: Cette entrée est mal formée',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.elements[0].locked: Cette entrée est mal formée',
        ]);
    }

    /** @return iterable<string, array{mixed}> */
    public static function lockedValuesNotBoolean(): iterable
    {
        yield 'a string' => ['yes'];
        yield 'the string true' => ['true'];
        yield 'an integer' => [1];
        yield 'null' => [null];
        yield 'a list' => [[true]];
    }

    /**
     * Element groups (#1536): a root list of groups, each named by its members' `group`, comes back
     * as sent. A group's label may be empty, and its side is stored as an element's is.
     */
    public function test_a_plot_with_two_groups_is_stored_and_read_back(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 8.0],
            'elements' => [
                ['id' => 'el-1', 'icon' => 'person_marker', 'x' => 0.3, 'y' => 0.7, 'rotation' => 0, 'label' => 'Guitariste', 'colour' => null, 'group' => 'gr-1'],
                ['id' => 'el-2', 'icon' => 'pedalboard', 'x' => 0.3, 'y' => 0.8, 'rotation' => 0, 'label' => 'Pédalier', 'colour' => null, 'group' => 'gr-1'],
                ['id' => 'el-3', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.5, 'rotation' => 0, 'label' => 'Ampli', 'colour' => null, 'group' => 'gr-1'],
                ['id' => 'el-4', 'icon' => 'kick_drum', 'x' => 0.6, 'y' => 0.3, 'rotation' => 0, 'label' => null, 'colour' => null, 'group' => 'gr-2'],
                ['id' => 'el-5', 'icon' => 'snare_drum', 'x' => 0.65, 'y' => 0.35, 'rotation' => 0, 'label' => null, 'colour' => null, 'group' => 'gr-2'],
                ['id' => 'el-6', 'icon' => 'vocal_mic', 'x' => 0.5, 'y' => 0.9, 'rotation' => 0, 'label' => 'Chant', 'colour' => null],
            ],
            'legend' => [],
            'groups' => [
                ['id' => 'gr-1', 'label' => 'Guitare 1', 'label_side' => 'right'],
                ['id' => 'gr-2', 'label' => null],
            ],
        ];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => $plot,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
        $stored = self::getContainer()->get(TechRiderItemRepository::class)
            ->findOneByIdAndRider((string) $item->id, $rider);
        $this->assertSame($plot, $stored?->content);
    }

    /** A member names a group the list does not hold: the PDF would have nothing to place it with. */
    public function test_an_element_naming_a_group_not_listed_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => [
                    ['id' => 'el-1', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.5, 'group' => 'gr-1'],
                    ['id' => 'el-2', 'icon' => 'pedalboard', 'x' => 0.3, 'y' => 0.8, 'group' => 'gr-1'],
                    ['id' => 'el-3', 'icon' => 'vocal_mic', 'x' => 0.5, 'y' => 0.9, 'group' => 'gr-9'],
                ],
                'groups' => [['id' => 'gr-1', 'label' => 'Guitare 1']],
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.elements[2].group',
                    'message' => "Ce groupe n'existe pas dans le plan de scène",
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => "plot.elements[2].group: Ce groupe n'existe pas dans le plan de scène",
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => "plot.elements[2].group: Ce groupe n'existe pas dans le plan de scène",
        ]);
    }

    /** The editor undoes a group left with one member, so a plot never holds one. */
    public function test_a_group_with_one_member_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => [
                    ['id' => 'el-1', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.5, 'group' => 'gr-1'],
                    ['id' => 'el-2', 'icon' => 'pedalboard', 'x' => 0.3, 'y' => 0.8, 'group' => 'gr-1'],
                    ['id' => 'el-3', 'icon' => 'vocal_mic', 'x' => 0.5, 'y' => 0.9, 'group' => 'gr-2'],
                ],
                'groups' => [['id' => 'gr-1', 'label' => 'Guitare 1'], ['id' => 'gr-2', 'label' => 'Chant']],
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.groups[1]',
                    'message' => 'Un groupe doit compter au moins deux éléments',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.groups[1]: Un groupe doit compter au moins deux éléments',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.groups[1]: Un groupe doit compter au moins deux éléments',
        ]);
    }

    /** A refused element list is reported once, not again as groups left without members. */
    public function test_groups_beside_an_element_list_that_is_not_a_list_report_the_list_only(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => 'not a list',
                'groups' => [['id' => 'gr-1', 'label' => 'Guitare 1']],
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.elements',
                    'message' => 'Ce champ doit être une liste',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.elements: Ce champ doit être une liste',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.elements: Ce champ doit être une liste',
        ]);
    }

    /** Members name their group by id, so two groups sharing one could not be told apart. */
    public function test_two_groups_sharing_an_id_are_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => [
                    ['id' => 'el-1', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.5, 'group' => 'same'],
                    ['id' => 'el-2', 'icon' => 'pedalboard', 'x' => 0.3, 'y' => 0.8, 'group' => 'same'],
                    ['id' => 'el-3', 'icon' => 'bass_amp', 'x' => 0.7, 'y' => 0.5, 'group' => 'same'],
                    ['id' => 'el-4', 'icon' => 'vocal_mic', 'x' => 0.7, 'y' => 0.8, 'group' => 'same'],
                ],
                'groups' => [['id' => 'same', 'label' => 'Guitare 1'], ['id' => 'same', 'label' => 'Basse']],
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.groups',
                    'message' => 'Chaque groupe doit avoir un identifiant unique',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.groups: Chaque groupe doit avoir un identifiant unique',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.groups: Chaque groupe doit avoir un identifiant unique',
        ]);
    }

    /** A group's label is printed in place of its members', so it is bounded as theirs are. */
    public function test_an_over_length_group_label_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => [
                    ['id' => 'el-1', 'icon' => 'guitar_amp', 'x' => 0.3, 'y' => 0.5, 'group' => 'gr-1'],
                    ['id' => 'el-2', 'icon' => 'pedalboard', 'x' => 0.3, 'y' => 0.8, 'group' => 'gr-1'],
                ],
                'groups' => [['id' => 'gr-1', 'label' => str_repeat('é', TechRiderStagePlot::MAX_LABEL_LENGTH + 1)]],
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.groups[0].label',
                    'message' => 'Le libellé ne peut pas dépasser 60 caractères',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.groups[0].label: Le libellé ne peut pas dépasser 60 caractères',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.groups[0].label: Le libellé ne peut pas dépasser 60 caractères',
        ]);
    }

    /** One more group than the cap, which no plot of MAX_ELEMENTS could need. */
    public function test_more_groups_than_the_cap_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => [
                'version' => 1,
                'elements' => [],
                'groups' => array_map(
                    static fn (int $index): array => ['id' => 'gr-' . $index, 'label' => null],
                    range(0, TechRiderStagePlot::MAX_GROUPS),
                ),
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'plot.groups',
                    'message' => 'Un plan de scène ne peut pas dépasser 60 groupes',
                    'code' => TechRiderStagePlot::ERROR_CODE,
                ],
            ],
            'detail' => 'plot.groups: Un plan de scène ne peut pas dépasser 60 groupes',
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'plot.groups: Un plan de scène ne peut pas dépasser 60 groupes',
        ]);
    }

    public function test_an_unknown_label_side_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label_side' => 'diagonal'],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].label_side', "Côté d'étiquette inconnu");
    }

    /** An element with no label has no side to store, so a null is the same as leaving it out. */
    public function test_a_null_label_side_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => null, 'label_side' => null],
            ]],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'stage_plot',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => null, 'label_side' => null],
            ]],
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * The inverse of what this used to assert. Rotation was capped at quarter turns while the export
     * engine was undecided, because arbitrary angles were not renderable everywhere; #741 settled on
     * Chromium, which turns by any angle, so 45 is now a perfectly ordinary value.
     */
    public function test_an_arbitrary_angle_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'rotation' => 47],
            ]],
        ]);

        $this->assertResponseIsSuccessful();
    }

    /**
     * Stored verbatim, not rounded to anything. An editor that snaps to 15 degrees is a convenience;
     * the document has to keep whatever angle it was given, or a plot drawn with Alt held comes back
     * subtly different from the one that was saved.
     */
    public function test_an_arbitrary_angle_survives_the_round_trip_unrounded(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $plot = ['version' => 1, 'elements' => [
            ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'rotation' => 47],
        ]];

        $this->put($user, $bandSpace, $rider, $item, ['plot' => $plot]);
        $this->assertResponseIsSuccessful();

        $stored = self::getContainer()->get(TechRiderItemRepository::class)->find((string) $item->id);
        $this->assertSame($plot, $stored?->content);
    }

    /**
     * Both ends of the range, and 359 is the one that matters: it is the only value that catches the
     * upper bound being written as >= rather than >. Every other accepted angle sits comfortably
     * inside, so without this the off-by-one passes.
     */
    #[DataProvider('acceptedRotationProvider')]
    public function test_an_accepted_rotation_is_stored(int $rotation): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'rotation' => $rotation],
            ]],
        ]);

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function acceptedRotationProvider(): iterable
    {
        yield 'the lower bound' => [TechRiderStagePlot::MIN_ROTATION];
        yield 'the upper bound' => [TechRiderStagePlot::MAX_ROTATION];
        yield 'a quarter turn' => [270];
    }

    /**
     * What is actually out of bounds now. 360 and a negative are refused so an angle has exactly one
     * representation, and a float is refused so 90 and 90.0 cannot both mean the same rotation.
     *
     * One case per test rather than one payload with three bad elements, because assertViolation
     * asserts the whole response body and therefore exactly one violation.
     */
    #[DataProvider('invalidRotationProvider')]
    public function test_an_out_of_range_rotation_is_refused(int|float|string $rotation): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'rotation' => $rotation],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].rotation', 'La rotation doit être un entier de 0 à 359 degrés');
    }

    /**
     * @return iterable<string, array{int|float|string}>
     */
    public static function invalidRotationProvider(): iterable
    {
        yield 'a full turn, which is the same angle as zero' => [360];
        yield 'a negative angle' => [-1];
        // This one only reaches the server as a float because jsonRequest() encodes with
        // JSON_PRESERVE_ZERO_FRACTION; a plain json_encode(90.0) emits 90 and decodes back to an int.
        // So it guards against a hand-written or non-JavaScript client, not against our own frontend,
        // which cannot produce a trailing .0 through JSON.stringify at all.
        yield 'a whole angle written as a float' => [90.0];
        yield 'a numeric string' => ['90'];
    }

    public function test_an_unknown_icon_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'theremin', 'x' => 0.5, 'y' => 0.5],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].icon', 'Icône inconnue');
    }

    public function test_an_unknown_colour_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'colour' => 'chartreuse'],
            ]],
        ]);

        $this->assertViolation('plot.elements[0].colour', 'Couleur inconnue');
    }

    /**
     * A client sending `posX` would otherwise get a success and a plot that quietly lost its
     * positions.
     */
    public function test_an_unknown_key_in_an_element_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'posX' => 12],
            ]],
        ]);

        $this->assertViolation('plot.elements[0]', 'Champ inconnu dans le plan de scène');
    }

    public function test_an_unknown_top_level_key_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [], 'background' => 'stage.png'],
        ]);

        $this->assertViolation('plot', 'Champ inconnu dans le plan de scène');
    }

    /** A document with no version is one whose shape nobody can vouch for. */
    public function test_a_wrong_or_missing_version_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['elements' => []]]);

        $this->assertViolation('plot.version', 'Version de plan de scène non prise en charge');
    }

    public function test_more_elements_than_the_cap_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $elements = [];
        for ($index = 0; $index <= TechRiderStagePlot::MAX_ELEMENTS; $index++) {
            $elements[] = ['id' => 'el-' . $index, 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5];
        }

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => $elements]]);

        $this->assertViolation('plot.elements', 'Un plan de scène ne peut pas dépasser 120 éléments');
    }

    public function test_exactly_the_element_cap_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $elements = [];
        for ($index = 0; $index < TechRiderStagePlot::MAX_ELEMENTS; $index++) {
            $elements[] = ['id' => 'el-' . $index, 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5];
        }

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => $elements]]);

        $this->assertResponseIsSuccessful();
    }

    public function test_more_legend_entries_than_the_cap_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $legend = [];
        for ($index = 0; $index <= TechRiderStagePlot::MAX_LEGEND_ENTRIES; $index++) {
            $legend[] = ['icon' => 'drum_kit', 'label' => 'Entrée ' . $index];
        }

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'legend' => $legend]]);

        $this->assertViolation('plot.legend', 'La légende ne peut pas dépasser 20 entrées');
    }

    public function test_an_over_length_label_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [[
                'id' => 'el-1',
                'icon' => 'drum_kit',
                'x' => 0.5,
                'y' => 0.5,
                'label' => str_repeat('é', TechRiderStagePlot::MAX_LABEL_LENGTH + 1),
            ]]],
        ]);

        $this->assertViolation('plot.elements[0].label', 'Le libellé ne peut pas dépasser 60 caractères');
    }

    public function test_an_aspect_ratio_outside_the_range_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'stage' => ['aspect_ratio' => 9.0], 'elements' => []],
        ]);

        $this->assertViolation('plot.stage.aspect_ratio', 'Le format de scène doit être compris entre 0.5 et 3');
    }

    /** A refused save must leave the stored plot alone, as the patch list one does. */
    public function test_a_refused_save_leaves_the_stored_plot_intact(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $existing = ['version' => 1, 'elements' => [
            ['id' => 'keep', 'icon' => 'drum_kit', 'x' => 0.2, 'y' => 0.3],
        ]];
        $item->content = $existing;
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 5.0, 'y' => 0.5],
            ]],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSame(
            $existing,
            self::getContainer()->get(TechRiderItemRepository::class)
                ->findOneByIdAndRider((string) $item->id, $rider)?->content,
        );
    }

    /**
     * The hole this endpoint's validator would otherwise have. The generic item endpoints only
     * check the content column's size and depth, so if they accepted a stage plot's content they
     * would be a way to store an unknown icon and off-stage coordinates with every structural rule
     * bypassed. The strict validator has to be the only door in.
     */
    public function test_the_generic_create_endpoint_refuses_stage_plot_content(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items',
            [
                'title' => 'Contournement',
                'type' => 'stage_plot',
                // Every rule in the plot validator broken at once.
                'content' => [
                    'version' => 999,
                    'unknown_top_level_key' => 'x',
                    'elements' => [
                        ['id' => 'x', 'icon' => 'pas_une_icone', 'x' => 50.0, 'y' => -30.0, 'rotation' => 360],
                    ],
                ],
            ],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Un plan de scène se modifie via son endpoint dédié',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Un plan de scène se modifie via son endpoint dédié',
        ]);
    }

    public function test_the_generic_patch_endpoint_refuses_stage_plot_content(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PATCH',
            $this->itemUrl($bandSpace, $rider, $item),
            ['content' => ['version' => 999, 'elements' => [['id' => 'x', 'icon' => 'pas_une_icone', 'x' => 9.0, 'y' => 9.0]]]],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Un plan de scène se modifie via son endpoint dédié',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Un plan de scène se modifie via son endpoint dédié',
        ]);

        $this->assertNull(
            self::getContainer()->get(TechRiderItemRepository::class)
                ->findOneByIdAndRider((string) $item->id, $rider)?->content,
        );
    }

    /**
     * The plot carries no byte ceiling of its own, unlike a generic content write, so the strings
     * inside it are what has to be bounded.
     */
    public function test_an_over_length_element_id_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [[
                'id' => str_repeat('a', TechRiderStagePlot::MAX_ELEMENT_ID_LENGTH + 1),
                'icon' => 'drum_kit',
                'x' => 0.5,
                'y' => 0.5,
            ]]],
        ]);

        $this->assertViolation(
            'plot.elements[0].id',
            "L'identifiant ne peut pas dépasser 64 caractères",
        );
    }

    /** An editor keying its canvas by id would silently drop one of a duplicated pair. */
    public function test_two_elements_sharing_an_id_are_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'same', 'icon' => 'drum_kit', 'x' => 0.1, 'y' => 0.1],
                ['id' => 'same', 'icon' => 'guitar_amp', 'x' => 0.2, 'y' => 0.2],
            ]],
        ]);

        $this->assertViolation('plot.elements', 'Chaque élément doit avoir un identifiant unique');
    }

    public function test_saving_a_plot_on_another_item_type_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider'])->create();
        $textItem = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Text,
            'title' => 'Sonorisation',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $textItem, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Seul un élément de type plan de scène peut contenir un plan de scène',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Seul un élément de type plan de scène peut contenir un plan de scène',
        ]);
    }

    public function test_saving_onto_an_item_of_another_rider_is_not_found(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $otherRider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();
        $theirItem = TechRiderItemFactory::new([
            'techRider' => $otherRider,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Ailleurs',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $theirItem, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Élément introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Élément introuvable',
        ]);
    }

    public function test_saving_a_plot_is_recorded_in_the_activity_feed(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'plot' => ['version' => 1, 'elements' => [
                ['id' => 'el-1', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5],
                ['id' => 'el-2', 'icon' => 'guitar_amp', 'x' => 0.2, 'y' => 0.4],
            ]],
        ]);
        $this->assertResponseIsSuccessful();

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id);

        $this->assertCount(1, $activities);
        $this->assertSame('rider_stage_plot_updated', $activities[0]->type);
        $this->assertSame([
            'rider_name' => 'Rider',
            'title' => 'Plan de scène',
            'element_count' => 2,
        ], $activities[0]->payload);
    }

    /**
     * The plot autosaves on a debounce since #1089, so a save inside the window is folded into the
     * member's existing entry: every drag would otherwise become a line in the feed. The earlier
     * entry is seeded, because loginUser() only survives one request.
     */
    public function test_a_save_inside_the_window_is_coalesced_into_the_existing_entry(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        BandSpaceActivityFactory::new([
            'bandSpace' => $bandSpace,
            'module' => BandSpaceModule::Rider,
            'type' => 'rider_stage_plot_updated',
            'resourceId' => (string) $item->id,
            'actor' => $user,
            'creationDatetime' => new DateTime('-1 minute'),
        ])->create();

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id));
    }

    public function test_saving_a_plot_as_a_non_member_is_forbidden(): void
    {
        [, $bandSpace, $rider, $item] = $this->seed();
        $outsider = UserFactory::new()->create(['username' => 'outsider', 'email' => 'outsider@test.com']);

        $this->put($outsider, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas membre de ce Band Space",
            'status' => 403,
            'type' => '/errors/403',
            'description' => "Tu n'es pas membre de ce Band Space",
        ]);
    }

    public function test_saving_a_plot_is_blocked_when_the_space_is_pending_deletion(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => new DateTimeImmutable('+30 days'),
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider'])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Plan de scène',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
        ]);
    }

    public function test_saving_a_plot_on_an_archived_rider_is_blocked(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Rider',
            'archiveDatetime' => new DateTimeImmutable('-1 day'),
        ])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Plan de scène',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $item, ['plot' => ['version' => 1, 'elements' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce tech rider est archivé, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Ce tech rider est archivé, les modifications sont désactivées',
        ]);
    }

    private function assertViolation(string $propertyPath, string $message): void
    {
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => $propertyPath, 'message' => $message, 'code' => TechRiderStagePlot::ERROR_CODE],
            ],
            'detail' => $propertyPath . ': ' . $message,
            'type' => '/validation_errors/' . TechRiderStagePlot::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => $propertyPath . ': ' . $message,
        ]);
    }

    /**
     * @return array{User, BandSpace, TechRider, TechRiderItem}
     */
    private function seed(): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider'])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Plan de scène',
            'position' => 0,
        ])->create();

        return [$user, $bandSpace, $rider, $item];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function put(User $user, BandSpace $bandSpace, TechRider $rider, TechRiderItem $item, array $payload): void
    {
        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/stage_plot',
            $payload,
            self::HEADERS,
        );
    }

    private function itemUrl(BandSpace $bandSpace, TechRider $rider, TechRiderItem $item): string
    {
        return '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items/' . $item->id;
    }
}
