<?php declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use App\Http\RateLimitedAccess;
use App\Security\Native\NativeOAuthAttemptLimiter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\MonotonicClock;
use Symfony\Component\Clock\NativeClock;

/**
 * The current time is a dependency: a service injects `Psr\Clock\ClockInterface`, an entity, which cannot be
 * injected, stores `new DatePoint()` and is given the time it decides with. Both read the same clock, so a test
 * freezes them together. And every date is immutable: no entity holds a mutable one, no code builds one (#1630).
 *
 * What the scan cannot see is a value that holds a relative date, as in `new \DateTimeImmutable($window)`.
 */
class CurrentTimeCoverageTest extends TestCase
{
    private const string SOURCE_DIR = 'src';

    /** Foundry stories and factories: dev data, built around today on purpose. */
    private const string EXCLUDED_DIR = 'Fixtures/';

    private const string ENTITY_DIR = 'Entity/';

    /** Read by a case of currentTimeReads(). */
    public const string RELATIVE_WINDOW = '-1 day';

    /**
     * Any addition here needs a reason why the class cannot use the clock.
     *
     * @var array<class-string, string>
     */
    private const array ALLOWED = [
        RateLimitedAccess::class => 'Compares with the retry date of the rate limiter, which reads the system time and ignores the clock.',
        NativeOAuthAttemptLimiter::class => 'Compares with the retry date of the rate limiter, which reads the system time and ignores the clock.',
    ];

    /** The functions that always read the current time. */
    private const array CLOCK_FUNCTIONS = ['time', 'microtime', 'localtime', 'getdate', 'gettimeofday', 'Symfony\Component\Clock\now'];

    /** The functions that read it when the timestamp is left out, with the number of arguments that avoids it. */
    private const array CLOCK_FUNCTIONS_BY_DEFAULT = ['date' => 2, 'gmdate' => 2, 'idate' => 2, 'mktime' => 6, 'gmmktime' => 6];

    /** The functions that take a date as text, like the constructor of a date. */
    private const array DATE_FUNCTIONS = ['date_create_immutable', 'strtotime'];

    private const array MUTABLE_DATE_FUNCTIONS = ['date_create', 'date_create_from_format'];

    private const array DATE_CLASSES = ['DateTimeImmutable', DatePoint::class];

    /** A mutable date, or a clock that is not the injected one. */
    private const array FORBIDDEN_CLASSES = ['DateTime', Clock::class, NativeClock::class, MonotonicClock::class];

    private const array MUTABLE_TYPES = [Types::DATETIME_MUTABLE, Types::DATE_MUTABLE, Types::TIME_MUTABLE, Types::DATETIMETZ_MUTABLE];

    /** The clock of the database, which no test can freeze. */
    private const string SQL_CLOCK = '/\b(?:(?i:NOW|SYSDATE|CURDATE|CURTIME|UNIX_TIMESTAMP|UTC_\w+|CURRENT_\w+)\s*\(|(?:CURRENT_(?:DATE|TIME|TIMESTAMP)|LOCALTIME(?:STAMP)?)\b)/';

    /** The default of a column is written by the schema, not by a query. */
    private const string COLUMN_DEFAULT = 'CURRENT_TIMESTAMP';

    /** Stands for a value in the text a date is built from. */
    private const string VALUE = "\0";

    private const string FIXED_DATE = '/\d{4}-\d{2}|@/';

    /** `today 10:30`, `-{value} days`, but not `{value} +1 day`, which moves a given date. */
    private const string RELATIVE_DATE = '/^\s*(?:now|today|midnight|noon|yesterday|tomorrow|first|last|next)|\0\s*(?:sec|min|hour|day|week|fortnight|month|year)/i';

    public function test_the_current_time_is_read_from_the_clock_and_every_date_is_immutable(): void
    {
        $violations = array_diff_key($this->violations(), array_flip($this->allowedFiles()));

        self::assertSame([], $violations, sprintf(
            "These classes read the current time without the clock, or hold a mutable date.\n"
            . "Inject Psr\\Clock\\ClockInterface in a service, store new DatePoint() in an entity, type a date column\n"
            . "\\DateTimeImmutable, or add the class to ALLOWED in %s with a reason.\n",
            self::class,
        ));
    }

    public function test_the_exceptions_have_no_stale_entries(): void
    {
        self::assertSame([], array_values(array_diff($this->allowedFiles(), array_keys($this->violations()))), 'Remove the entries that now use the clock.');
    }

    #[DataProvider('currentTimeReads')]
    public function test_a_current_time_read_is_found(string $code): void
    {
        self::assertNotSame([], $this->forbiddenDatesIn('<?php ' . $code, isEntity: false));
    }

    /** @return iterable<string, array{string}> */
    public static function currentTimeReads(): iterable
    {
        yield 'no argument' => ['new \DateTimeImmutable();'];
        yield 'mutable' => ['new \DateTime();'];
        yield 'imported' => ['use DateTimeImmutable; new DateTimeImmutable();'];
        yield 'now' => ['new \DateTimeImmutable("now", $timezone);'];
        yield 'today' => ['new \DateTimeImmutable("today");'];
        yield 'interval' => ['new \DateTimeImmutable("-30 days midnight");'];
        yield 'formatted interval' => ['new \DateTimeImmutable(sprintf("-%d days", $days));'];
        yield 'interpolated interval' => ['new \DateTimeImmutable("-{$days} days");'];
        yield 'concatenated interval' => ['new \DateTimeImmutable("-" . ($days - 1) . " days");'];
        yield 'interval in a class constant' => ['class A { const SINCE = "-1 day"; function b() { new \DateTimeImmutable(self::SINCE); } }'];
        yield 'interval in a constant of another class' => ['new \DateTimeImmutable(\\' . self::class . '::RELATIVE_WINDOW);'];
        yield 'format in a class constant' => ['class A { const SINCE = "-%d days"; function b() { new \DateTimeImmutable(sprintf(self::SINCE, 3)); } }'];
        yield 'long interval' => ['new \DateTimeImmutable("-3600 seconds");'];
        yield 'time of today' => ['new \DateTimeImmutable("10:30");'];
        yield 'fallback' => ['new \DateTimeImmutable($filters["to"] ?? "now");'];
        yield 'short fallback' => ['new \DateTimeImmutable($from ?: "today");'];
        yield 'one case of a choice' => ['new \DateTimeImmutable(match ($period) { "day" => "-1 day", default => $from });'];
        yield 'time zone alone' => ['new \DateTimeImmutable(timezone: $timezone);'];
        yield 'DatePoint in a service' => ['use Symfony\Component\Clock\DatePoint; new DatePoint();'];
        yield 'format completed with the current time' => ['\DateTimeImmutable::createFromFormat("Y-m-d", $day);'];
        yield 'function' => ['time();'];
        yield 'date without a timestamp' => ['date("Y");'];
        yield 'relative strtotime' => ['strtotime("-1 day");'];
        yield 'relative date_create' => ['date_create_immutable("now");'];
        yield 'static clock' => ['\Symfony\Component\Clock\Clock::get();'];
        yield 'clock built by hand' => ['new \Symfony\Component\Clock\NativeClock();'];
        yield 'clock of the database' => ['$sql = "INSERT INTO a VALUES (NOW())";'];
        yield 'clock of the database without parentheses' => ['$sql = "INSERT INTO a VALUES (CURRENT_TIMESTAMP)";'];
    }

    #[DataProvider('mutableDates')]
    public function test_a_mutable_date_is_found_even_when_it_is_a_given_one(string $code): void
    {
        self::assertNotSame([], $this->forbiddenDatesIn('<?php ' . $code, isEntity: false));
    }

    /** @return iterable<string, array{string}> */
    public static function mutableDates(): iterable
    {
        yield 'input' => ['new \DateTime($data->date);'];
        yield 'fixed date' => ['use DateTime; new DateTime("2026-12-27 10:00:00");'];
        yield 'complete format' => ['\DateTime::createFromFormat("!Y-m-d", $day);'];
        yield 'copy of an immutable date' => ['\DateTime::createFromImmutable($date);'];
        yield 'function' => ['date_create($data->date);'];
        yield 'function with a format' => ['date_create_from_format("!Y-m-d", $day);'];
    }

    #[DataProvider('otherDates')]
    public function test_a_date_that_does_not_depend_on_the_current_time_is_left_alone(string $code): void
    {
        self::assertSame([], $this->forbiddenDatesIn('<?php ' . $code, isEntity: false));
    }

    /** @return iterable<string, array{string}> */
    public static function otherDates(): iterable
    {
        yield 'input' => ['new \DateTimeImmutable($data->date);'];
        yield 'fixed date' => ['new \DateTimeImmutable("2026-12-27 10:00:00");'];
        yield 'timestamp' => ['new \DateTimeImmutable("@" . $timestamp);'];
        yield 'formatted date' => ['new \DateTimeImmutable(sprintf("%04d-%02d-01", $year, $month));'];
        yield 'end of a given day' => ['new \DateTimeImmutable($date->format("Y-m-d") . " 23:59:59", $timezone);'];
        yield 'day after a given date' => ['new \DateTimeImmutable("{$day} +1 day");'];
        yield 'DatePoint of an input' => ['use Symfony\Component\Clock\DatePoint; new DatePoint($data->date);'];
        yield 'input read by a function' => ['date_create_immutable($data->date); strtotime($data->date);'];
        yield 'complete format' => ['\DateTimeImmutable::createFromFormat("Y-m-d H:i:s", $date); \DateTimeImmutable::createFromFormat("!Y-m-d", $day);'];
        yield 'date with a timestamp' => ['date("Y", $timestamp);'];
        yield 'method with the name of a function' => ['$this->time(); $a->date("Y");'];
        yield 'column default' => ['#[Column(options: ["default" => "CURRENT_TIMESTAMP"])] class A {}'];
    }

    public function test_an_entity_stores_the_current_time_with_a_date_point(): void
    {
        $code = '<?php use Symfony\Component\Clock\DatePoint; $this->creationDatetime = new DatePoint();';

        self::assertSame([], $this->forbiddenDatesIn($code, isEntity: true));
        self::assertNotSame([], $this->forbiddenDatesIn($code, isEntity: false));
        self::assertNotSame([], $this->forbiddenDatesIn('<?php $this->creationDatetime = new \DateTimeImmutable();', isEntity: true));
    }

    public function test_an_entity_does_not_decide_with_the_current_time(): void
    {
        $code = '<?php use Symfony\Component\Clock\DatePoint; return $this->expirationDatetime < new DatePoint();';

        self::assertNotSame([], $this->forbiddenDatesIn($code, isEntity: true));
    }

    /**
     * Guards against the scan silently matching nothing, which would make the first test pass vacuously.
     */
    public function test_the_scan_actually_finds_the_classes_and_the_date_columns(): void
    {
        self::assertGreaterThan(1500, count($this->sourceFiles()));
        self::assertGreaterThan(150, array_sum(array_map(
            fn (string $file): int => count($this->dateColumns($file)),
            array_filter($this->sourceFiles(), $this->isEntity(...)),
        )));
    }

    /** @return array<string, list<string>> what is wrong, by file */
    private function violations(): array
    {
        /** @var array<string, list<string>>|null $violations the scan takes seconds, and every test reads the same files */
        static $violations = null;

        if ($violations === null) {
            $violations = [];
            foreach ($this->sourceFiles() as $file) {
                $code = (string) file_get_contents($this->sourceDirectory() . $file);
                $violations[$file] = [
                    ...$this->forbiddenDatesIn($code, $this->isEntity($file)),
                    ...($this->isEntity($file) ? $this->mutableColumns($file) : []),
                ];
            }
            $violations = array_filter($violations);
        }

        return $violations;
    }

    /** @return list<string> */
    private function forbiddenDatesIn(string $code, bool $isEntity): array
    {
        $statements = new NodeTraverser(new NameResolver())->traverse(new ParserFactory()->createForHostVersion()->parse($code) ?? []);

        $constants = [];
        foreach (new NodeFinder()->findInstanceOf($statements, Node\Const_::class) as $constant) {
            $constants[$constant->name->toString()] = $constant->value;
        }

        $stamps = $isEntity ? $this->stampsIn($statements) : [];

        $reads = new NodeFinder()->find($statements, fn (Node $node): bool => match (true) {
            $node instanceof Expr\New_ && $node->class instanceof Node\Name => in_array($node->class->toString(), self::FORBIDDEN_CLASSES, true)
                || (in_array($node->class->toString(), self::DATE_CLASSES, true)
                    && !in_array($node, $stamps, true)
                    && $this->isRelativeToNow($node->getArgs(), $constants)),
            $node instanceof Expr\StaticCall && $node->class instanceof Node\Name => in_array($node->class->toString(), self::FORBIDDEN_CLASSES, true)
                || (in_array($node->class->toString(), self::DATE_CLASSES, true)
                    && $node->name instanceof Node\Identifier && $node->name->toString() === 'createFromFormat'
                    && $this->completesWithTheCurrentTime($this->textOf($node->getArgs()[0]->value, $constants))),
            $node instanceof Expr\FuncCall && $node->name instanceof Node\Name => in_array($node->name->toString(), [...self::CLOCK_FUNCTIONS, ...self::MUTABLE_DATE_FUNCTIONS], true)
                || count($node->args) < (self::CLOCK_FUNCTIONS_BY_DEFAULT[$node->name->toString()] ?? 0)
                || (in_array($node->name->toString(), self::DATE_FUNCTIONS, true) && $this->isRelativeToNow($node->getArgs(), $constants)),
            $node instanceof Scalar\String_, $node instanceof Node\InterpolatedStringPart => $node->value !== self::COLUMN_DEFAULT
                && preg_match(self::SQL_CLOCK, $node->value) === 1,
            default => false,
        });

        return array_map(static fn (Node $node): string => 'line ' . $node->getStartLine() . ': reads the current time, or builds a mutable date', array_values($reads));
    }

    /**
     * The current time an entity stores. Anywhere else, as in a comparison, the entity decides with it, and is
     * given the time instead.
     *
     * @param array<Node> $statements
     *
     * @return list<Expr>
     */
    private function stampsIn(array $statements): array
    {
        $stamps = [];
        foreach (new NodeFinder()->findInstanceOf($statements, Expr\Assign::class) as $assignment) {
            if ($assignment->var instanceof Expr\PropertyFetch && $assignment->expr instanceof Expr\New_
                && $assignment->expr->class instanceof Node\Name && $assignment->expr->class->toString() === DatePoint::class) {
                $stamps[] = $assignment->expr;
            }
        }

        return $stamps;
    }

    /**
     * @param array<Node\Arg>    $arguments of a date constructor, or of a function that takes the same text
     * @param array<string, Expr> $constants the constants the file declares, by name
     */
    private function isRelativeToNow(array $arguments, array $constants): bool
    {
        $date = array_find($arguments, static fn (Node\Arg $argument): bool => in_array($argument->name?->toString(), [null, 'datetime'], true));

        return $date === null || array_any($this->choicesOf($date->value), function (Expr $choice) use ($constants): bool {
            $text = $this->textOf($choice, $constants);

            // Without a date, a text is completed with today. Around a value, it can also be the end of a given date.
            return str_contains($text, self::VALUE)
                ? preg_match(self::RELATIVE_DATE, $text) === 1
                : preg_match(self::FIXED_DATE, $text) === 0;
        });
    }

    /** @return list<Expr> the expressions a condition chooses between */
    private function choicesOf(Expr $expression): array
    {
        $choices = match (true) {
            $expression instanceof Expr\BinaryOp\Coalesce => [$expression->left, $expression->right],
            $expression instanceof Expr\Ternary => [$expression->if ?? $expression->cond, $expression->else],
            $expression instanceof Expr\Match_ => array_map(static fn (Node\MatchArm $arm): Expr => $arm->body, $expression->arms),
            default => null,
        };

        return $choices === null ? [$expression] : array_merge(...array_map($this->choicesOf(...), $choices));
    }

    /**
     * The text an expression builds, with VALUE where the scan does not know it.
     *
     * @param array<string, Expr> $constants
     */
    private function textOf(Expr $expression, array $constants): string
    {
        return match (true) {
            $expression instanceof Scalar\String_ => $expression->value,
            $expression instanceof Scalar\InterpolatedString => implode('', array_map(
                static fn (Node $part): string => $part instanceof Node\InterpolatedStringPart ? $part->value : self::VALUE,
                $expression->parts,
            )),
            $expression instanceof Expr\BinaryOp\Concat => $this->textOf($expression->left, $constants) . $this->textOf($expression->right, $constants),
            $expression instanceof Expr\FuncCall && $expression->name instanceof Node\Name && $expression->name->toString() === 'sprintf' => (string) preg_replace(
                '/%[^a-z%]*[a-z]/i',
                self::VALUE,
                $this->textOf($expression->getArgs()[0]->value, $constants),
            ),
            $expression instanceof Expr\ClassConstFetch && $expression->class instanceof Node\Name && $expression->name instanceof Node\Identifier => $this->constantText(
                $expression->class->toString(),
                $expression->name->toString(),
                $constants,
            ),
            default => self::VALUE,
        };
    }

    /** @param array<string, Expr> $constants */
    private function constantText(string $class, string $name, array $constants): string
    {
        if (in_array($class, ['self', 'static'], true)) {
            return isset($constants[$name]) ? $this->textOf($constants[$name], $constants) : self::VALUE;
        }

        $value = defined("{$class}::{$name}") ? constant("{$class}::{$name}") : null;

        return is_string($value) ? $value : self::VALUE;
    }

    /** Without `!` or `|`, createFromFormat() takes from the current time what the format leaves out. */
    private function completesWithTheCurrentTime(string $format): bool
    {
        return !str_contains($format, self::VALUE)
            && strpbrk($format, '!|U') === false
            && (strpbrk($format, 'Yy') === false || strpbrk($format, 'GHgh') === false);
    }

    /** @return list<string> */
    private function mutableColumns(string $file): array
    {
        $mutable = array_filter($this->dateColumns($file), static function (\ReflectionProperty $property): bool {
            $type = $property->getAttributes(Column::class)[0]->newInstance()->type;
            $phpType = $property->getType();

            return in_array($type, self::MUTABLE_TYPES, true)
                || !$phpType instanceof \ReflectionNamedType
                || $phpType->getName() !== \DateTimeImmutable::class;
        });

        return array_values(array_map(static fn (\ReflectionProperty $property): string => '$' . $property->getName() . ': mutable date', $mutable));
    }

    /** @return list<\ReflectionProperty> */
    private function dateColumns(string $file): array
    {
        $class = 'App\\' . str_replace('/', '\\', substr($file, 0, -\strlen('.php')));
        if (!class_exists($class) && !trait_exists($class)) {
            return [];
        }

        return array_values(array_filter(new \ReflectionClass($class)->getProperties(), static function (\ReflectionProperty $property) use ($class): bool {
            $column = $property->getAttributes(Column::class)[0] ?? null;

            return $column !== null
                && $property->getDeclaringClass()->getName() === $class
                && (str_contains((string) $property->getType(), 'DateTime') || str_starts_with((string) $column->newInstance()->type, 'date'));
        }));
    }

    private function isEntity(string $file): bool
    {
        return str_starts_with($file, self::ENTITY_DIR);
    }

    /** @return list<string> */
    private function allowedFiles(): array
    {
        return array_map(static fn (string $class): string => str_replace(['App\\', '\\'], ['', '/'], $class) . '.php', array_keys(self::ALLOWED));
    }

    /** @return list<string> paths relative to the source directory */
    private function sourceFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->sourceDirectory(), \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && !str_starts_with($iterator->getSubPathname(), self::EXCLUDED_DIR)) {
                $files[] = $iterator->getSubPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function sourceDirectory(): string
    {
        // tests/Unit/Architecture -> project root
        return \dirname(__DIR__, 3) . '/' . self::SOURCE_DIR . '/';
    }
}
