<?php declare(strict_types=1);

namespace App\Service\Message;

use ApiPlatform\Metadata\Operation;

/** Which tab a presence heartbeat comes from: one member can have the chat open in several (#1040). */
readonly class ChatPresenceTab
{
    private const string SINGLE_TAB = 'default';

    /** The already validated `tab` parameter; a client that sends none counts as a single tab. */
    public function of(Operation $operation): string
    {
        $tab = $operation->getParameters()?->get('tab')?->getValue();

        return is_string($tab) && $tab !== '' ? $tab : self::SINGLE_TAB;
    }
}
