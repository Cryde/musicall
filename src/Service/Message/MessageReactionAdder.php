<?php declare(strict_types=1);

namespace App\Service\Message;

use App\Entity\Message\Message;
use App\Entity\User;
use App\Exception\TranslatableHttpException;
use App\Repository\Message\MessageReactionRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leaves one reaction, in the band chat and in a conversation alike, under a cap on the distinct
 * emojis a message carries (#1477): free choice must not let one person bury a message under eighty
 * different ones. A +1 on an emoji already there is always allowed.
 */
readonly class MessageReactionAdder
{
    /** Discord's number. */
    private const int MAX_DISTINCT_EMOJIS = 20;

    public function __construct(
        private MessageReactionRepository $messageReactionRepository,
    ) {
    }

    /**
     * Counted and written without a lock, so two simultaneous new emojis can take a message to 21:
     * one chip too many is cheaper than locking the message on every tap.
     *
     * @param string $key already validated by ReactionEmojiKey on the input
     *
     * @return bool whether a row was written, see MessageReactionRepository::add()
     */
    public function add(Message $message, User $user, string $key): bool
    {
        $emoji = ReactionEmoji::fromKey($key) ?? throw new \LogicException('A validated reaction key always reads.');
        $keysOnMessage = $this->messageReactionRepository->findEmojiKeysOn($message);
        if (!in_array($emoji->key, $keysOnMessage, true) && count($keysOnMessage) >= self::MAX_DISTINCT_EMOJIS) {
            throw new TranslatableHttpException(
                Response::HTTP_CONFLICT,
                'band_space.chat.reaction_limit',
                ['max' => (string) self::MAX_DISTINCT_EMOJIS],
            );
        }

        return $this->messageReactionRepository->add($message, $user, $emoji);
    }
}
