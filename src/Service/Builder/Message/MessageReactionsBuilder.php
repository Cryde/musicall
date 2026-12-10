<?php declare(strict_types=1);

namespace App\Service\Builder\Message;

use App\Enum\Message\MessageReactionEmoji;
use App\Repository\Message\MessageReactionRepository;

/**
 * The reaction row of a message, the same in the band chat and a direct conversation (#968, #1245),
 * with who reacted (#1476).
 *
 * @phpstan-import-type Reactor from MessageReactionRepository
 *
 * @phpstan-type ReactionUser array{id: string, display_name: string}
 * @phpstan-type Reaction array{key: string, emoji: string, count: int, has_reacted: bool, users: list<ReactionUser>}
 */
readonly class MessageReactionsBuilder
{
    private \Collator $collator;

    public function __construct()
    {
        $this->collator = new \Collator('root');
    }

    /**
     * Driven by the enum rather than by the rows, which is what makes the order the declaration order
     * whatever the database returns, and what keeps an emoji nobody used out of the payload.
     *
     * @param array<string, list<Reactor>> $reactorsByEmoji emoji slug => who left it, from
     *                                                      MessageReactionRepository::findReactorsByMessageIds()
     * @param \Closure(Reactor): string    $nameOf          what the conversation calls a reactor: the band's
     *                                                      name for them in a channel, the public name elsewhere
     *
     * @return list<Reaction>
     */
    public function build(array $reactorsByEmoji, string $viewerId, \Closure $nameOf): array
    {
        $reactions = [];
        foreach (MessageReactionEmoji::cases() as $emoji) {
            $reactors = $reactorsByEmoji[$emoji->value] ?? [];
            if ($reactors === []) {
                continue;
            }

            $users = $this->usersOf($reactors, $viewerId, $nameOf);
            $reactions[] = [
                'key' => $emoji->value,
                'emoji' => $emoji->character(),
                // Counted from the list, as readCount is, so the two cannot disagree.
                'count' => count($users),
                'has_reacted' => in_array($viewerId, array_column($users, 'id'), true),
                'users' => $users,
            ];
        }

        return $reactions;
    }

    /**
     * The viewer first, then the others by name. Reactions carry no time yet: once #1477 gives them
     * one, reaction order replaces the name.
     *
     * @param list<Reactor>          $reactors
     * @param \Closure(Reactor): string $nameOf
     *
     * @return list<ReactionUser>
     */
    private function usersOf(array $reactors, string $viewerId, \Closure $nameOf): array
    {
        $users = array_map(
            static fn (array $reactor): array => ['id' => $reactor['userId'], 'display_name' => $nameOf($reactor)],
            $reactors,
        );
        usort(
            $users,
            fn (array $left, array $right): int => ($right['id'] === $viewerId) <=> ($left['id'] === $viewerId)
                ?: ((int) $this->collator->compare($left['display_name'], $right['display_name']))
                ?: $left['id'] <=> $right['id'],
        );

        return $users;
    }
}
