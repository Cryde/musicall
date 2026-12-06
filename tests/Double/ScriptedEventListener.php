<?php declare(strict_types=1);

namespace App\Tests\Double;

/**
 * Runs what a test hands it when an event fires. Symfony 8.2 deprecates adding a listener to the
 * container's compiled dispatcher, so this one is declared in the container, on the events the
 * suite needs (config/services.yaml), and a test only says what it does.
 */
final class ScriptedEventListener
{
    /** @var array<string, list<\Closure>> */
    private array $reactions = [];

    public function on(string $eventName, \Closure $reaction): void
    {
        $this->reactions[$eventName][] = $reaction;
    }

    public function __invoke(object $event, string $eventName): void
    {
        foreach ($this->reactions[$eventName] ?? [] as $reaction) {
            $reaction($event);
        }
    }
}
