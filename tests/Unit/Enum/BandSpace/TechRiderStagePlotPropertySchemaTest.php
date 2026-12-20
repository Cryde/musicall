<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use PHPUnit\Framework\TestCase;

/**
 * The 3D models draw each property's default from a mirror of properties() (#1537): a default changed
 * on one side alone would move the inspector and the backline, and not the model, or the other way.
 * A size's unit and a choice's values are mirrored too (#1540): a riser's height is read in
 * centimetres, and each value an entry offers must be one its model can draw.
 */
class TechRiderStagePlotPropertySchemaTest extends TestCase
{
    private const string SCHEMA_PATH = 'assets/js/stagePlot/propertySchema.json';

    public function test_the_javascript_mirror_holds_each_model_s_defaults_and_ranges(): void
    {
        $this->assertSame(
            $this->fromPhp(),
            $this->fromJavaScript(),
            sprintf('The stage plot properties have drifted. Update %s from %s::properties(), in the same order.', self::SCHEMA_PATH, TechRiderStagePlotIcon::class),
        );
    }

    /**
     * Each model with properties, by its model name: a size's default, unit and range, a choice's
     * default and values.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function fromPhp(): array
    {
        $models = [];
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            foreach ([null, ...$icon->variants()] as $variant) {
                $properties = $icon->properties($variant);
                if ($properties === []) {
                    continue;
                }

                $models[$icon->modelName($variant)] = array_map(
                    static fn (array $property): array => $property['kind'] === 'number'
                        ? ['name' => $property['name'], 'default' => $property['default'], 'unit' => $property['unit'], 'min' => $property['min'], 'max' => $property['max']]
                        : ['name' => $property['name'], 'default' => $property['default'], 'values' => $property['values']],
                    $properties,
                );
            }
        }

        return $models;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function fromJavaScript(): array
    {
        $path = \dirname(__DIR__, 4) . '/' . self::SCHEMA_PATH;
        self::assertFileExists($path);
        $models = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        // JSON writes a whole number of inches as 22, which PHP reads back as an int.
        return array_map(
            static fn (array $properties): array => array_map(
                static fn (array $property): array => array_map(
                    static fn (mixed $value): mixed => is_int($value) ? (float) $value : $value,
                    $property,
                ),
                $properties,
            ),
            $models,
        );
    }
}
