<?php declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use App\Twig\DurationExtension;
use PHPUnit\Framework\TestCase;

/**
 * A class holding nothing but public static methods is a dependency its callers never declare: the
 * constructor does not show it and a test cannot replace it. Shared logic is a service, injected
 * through the constructor of the classes that use it (#1626).
 *
 * Named constructors, enum methods and private static methods are not what this looks for.
 */
class StaticOnlyClassCoverageTest extends TestCase
{
    private const string SOURCE_DIR = 'src';

    /**
     * Foundry stories and the content they load: dev data, that no service calls.
     */
    private const string EXCLUDED_DIR = 'Fixtures/';

    /**
     * Any addition here needs a reason why the class cannot be a service.
     *
     * @var array<class-string, string>
     */
    private const array ALLOWED_STATIC_ONLY = [
        DurationExtension::class => 'Twig calls it, through the `duration_format` filter: no class of the project depends on it.',
    ];

    public function test_no_class_holds_nothing_but_public_static_methods(): void
    {
        $staticOnly = array_diff($this->staticOnlyClasses(), array_keys(self::ALLOWED_STATIC_ONLY));

        self::assertSame([], array_values($staticOnly), sprintf(
            "These classes hold nothing but public static methods.\n"
            . "Make each one a service with ordinary methods, injected where it is used, or add it to\n"
            . "ALLOWED_STATIC_ONLY in %s with a reason.\n",
            self::class,
        ));
    }

    public function test_the_allow_list_has_no_stale_entries(): void
    {
        self::assertSame([], array_values(array_diff(array_keys(self::ALLOWED_STATIC_ONLY), $this->staticOnlyClasses())), 'Remove the entries that are no longer static only.');
    }

    /**
     * Guards against the scan silently matching nothing, which would make the first test pass vacuously.
     */
    public function test_the_scan_actually_finds_the_classes(): void
    {
        self::assertGreaterThan(1500, count($this->classes()));
    }

    /** @return list<class-string> */
    private function staticOnlyClasses(): array
    {
        return array_values(array_filter($this->classes(), static function (string $class): bool {
            $reflection = new \ReflectionClass($class);
            $methods = array_filter($reflection->getMethods(), static fn (\ReflectionMethod $method): bool => !$method->isConstructor());
            $hasPublicStaticMethod = array_any($methods, static fn (\ReflectionMethod $method): bool => $method->isStatic() && $method->isPublic());
            $hasInstanceMember = array_any($methods, static fn (\ReflectionMethod $method): bool => !$method->isStatic())
                || array_any($reflection->getProperties(), static fn (\ReflectionProperty $property): bool => !$property->isStatic());

            return !$reflection->isEnum() && $hasPublicStaticMethod && !$hasInstanceMember;
        }));
    }

    /** @return list<class-string> */
    private function classes(): array
    {
        // tests/Unit/Architecture -> project root
        $directory = \dirname(__DIR__, 3) . '/' . self::SOURCE_DIR;
        self::assertDirectoryExists($directory);

        $classes = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            $subPath = $iterator->getSubPathname();
            if ($file->getExtension() !== 'php' || str_starts_with($subPath, self::EXCLUDED_DIR)) {
                continue;
            }

            $class = 'App\\' . str_replace('/', '\\', substr($subPath, 0, -\strlen('.php')));
            if (class_exists($class)) {
                $classes[] = $class;
            }
        }

        sort($classes);

        return $classes;
    }
}
