<?php

declare(strict_types=1);

namespace App\Tests\Factory\Message;

use App\Date\AgendaSlot;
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

    /**
     * A date poll (#1646) on these slots, with the « Aucune ne me va » the server adds after them.
     *
     * @param array<string, AgendaSlot> $slots label => slot
     */
    public function withSlots(array $slots): static
    {
        return $this
            ->with(['kind' => ChatPollKind::Dates, 'allowsMultiple' => true])
            ->afterInstantiate(static function (ChatPoll $poll) use ($slots): void {
                foreach ($slots as $label => $slot) {
                    $poll->addSlot($slot, $label);
                }
                $poll->addNoneOption('Aucune ne me va');
            });
    }

    public static function class(): string
    {
        return ChatPoll::class;
    }
}
