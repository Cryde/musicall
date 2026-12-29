<?php

declare(strict_types=1);

namespace App\State\Provider\BandSpace\Chat;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BandSpace\Chat\ChatPollClose;
use Symfony\Component\HttpFoundation\Request;

/**
 * Closing took no body until #1646, and the app builds of that time send none: that still means « keep no slot »
 * rather than a syntax error. The processor finds the poll itself, under its lock.
 *
 * @implements ProviderInterface<ChatPollClose>
 */
readonly class ChatPollCloseProvider implements ProviderInterface
{
    /** What API Platform reads before it deserializes a body, see its DeserializeProvider. */
    private const string DESERIALIZED_ATTRIBUTE = 'deserialized';

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?ChatPollClose
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || $request->getContent() !== '') {
            return null;
        }
        $request->attributes->set(self::DESERIALIZED_ATTRIBUTE, true);

        return new ChatPollClose();
    }
}
