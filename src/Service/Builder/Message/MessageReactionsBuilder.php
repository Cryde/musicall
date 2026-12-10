<?php declare(strict_types=1);

namespace App\Service\Builder\Message;

use App\Enum\Message\MessageReactionEmoji;
use App\Repository\Message\MessageReactionRepository;
use App\Service\Message\ReactionEmoji;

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
     * Driven by the rows, so an emoji nobody used stays out of the payload.
     *
     * @param array<array-key, non-empty-list<Reactor>> $reactorsByEmoji emoji key => who left it, from
     *                                                                  MessageReactionRepository::findReactorsByMessageIds()
     * @param \Closure(Reactor): string                $nameOf          what the conversation calls a reactor: the band's
     *                                                                  name for them in a channel, the public name elsewhere
     *
     * @return list<Reaction>
     */
    public function build(array $reactorsByEmoji, string $viewerId, \Closure $nameOf): array
    {
        $reactions = [];
        foreach ($this->inDisplayOrder($reactorsByEmoji) as $key => $reactors) {
            $emoji = ReactionEmoji::fromStoredKey((string) $key);
            $users = $this->usersOf($reactors, $viewerId, $nameOf);
            $reactions[] = [
                'key' => $emoji->key,
                'emoji' => $emoji->character,
                // Counted from the list, as readCount is, so the two cannot disagree.
                'count' => count($users),
                'has_reacted' => in_array($viewerId, array_column($users, 'id'), true),
                'users' => $users,
            ];
        }

        return $reactions;
    }

    /**
     * By when each emoji first appeared on the message, so a new chip lands at the end and nothing
     * jumps (#1477). Ties, which every reaction older than #1477 shares with its message, fall back to
     * the order the eight quick picks used to impose, so an old message keeps the row it had.
     *
     * @param array<array-key, non-empty-list<Reactor>> $reactorsByEmoji
     *
     * @return array<array-key, non-empty-list<Reactor>>
     */
    private function inDisplayOrder(array $reactorsByEmoji): array
    {
        $quickPickRank = array_flip(MessageReactionEmoji::values());
        $firstAt = array_map(
            static fn (array $reactors): \DateTimeImmutable => min(array_column($reactors, 'reactedAt')),
            $reactorsByEmoji,
        );

        uksort(
            $reactorsByEmoji,
            static fn (int|string $left, int|string $right): int => $firstAt[$left] <=> $firstAt[$right]
                ?: ($quickPickRank[$left] ?? PHP_INT_MAX) <=> ($quickPickRank[$right] ?? PHP_INT_MAX)
                ?: strcmp((string) $left, (string) $right),
        );

        return $reactorsByEmoji;
    }

    /**
     * The viewer first, then the others in the order they reacted (#1477).
     *
     * @param list<Reactor>             $reactors
     * @param \Closure(Reactor): string $nameOf
     *
     * @return list<ReactionUser>
     */
    private function usersOf(array $reactors, string $viewerId, \Closure $nameOf): array
    {
        // The name and the id only break a tie within the same second, so a name is only looked up then.
        usort(
            $reactors,
            fn (array $left, array $right): int => ($right['userId'] === $viewerId) <=> ($left['userId'] === $viewerId)
                ?: $left['reactedAt'] <=> $right['reactedAt']
                ?: ((int) $this->collator->compare($nameOf($left), $nameOf($right)))
                ?: $left['userId'] <=> $right['userId'],
        );

        return array_map(
            static fn (array $reactor): array => ['id' => $reactor['userId'], 'display_name' => $nameOf($reactor)],
            $reactors,
        );
    }
}
