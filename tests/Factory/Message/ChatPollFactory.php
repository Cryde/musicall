<?php

declare(strict_types=1);

namespace App\Tests\Factory\Message;

use App\Entity\Message\ChatPoll;
use App\Enum\Message\ChatPollKind;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<ChatPoll>
 */
final class ChatPollFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'message' => MessageFactory::new(),
            'kind' => ChatPollKind::Question,
            'allowsMultiple' => false,
            'allowsMemberOptions' => false,
            'hidesResults' => false,
        ];
    }

    /** The answers its creator wrote, in this order. */
    public function withOptions(string ...$labels): static
    {
        return $this->afterInstantiate(static function (ChatPoll $poll) use ($labels): void {
            foreach ($labels as $label) {
                $poll->addOption($label);
            }
        });
    }

    public static function class(): string
    {
        return ChatPoll::class;
    }
}
