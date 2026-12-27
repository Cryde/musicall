<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Message;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Service\Message\ChatPresenceTab;
use PHPUnit\Framework\TestCase;

class ChatPresenceTabTest extends TestCase
{
    public function test_a_heartbeat_names_its_tab(): void
    {
        $this->assertSame('tab-2', new ChatPresenceTab()->of($this->heartbeatWithTab('tab-2')));
    }

    /** An app build from before the parameter sends none: it still counts, as one tab. */
    public function test_a_heartbeat_without_a_tab_counts_as_a_single_one(): void
    {
        $this->assertSame('default', new ChatPresenceTab()->of($this->heartbeatWithTab(null)));
        $this->assertSame('default', new ChatPresenceTab()->of($this->heartbeatWithTab('')));
        $this->assertSame('default', new ChatPresenceTab()->of(new Post()));
    }

    private function heartbeatWithTab(?string $tab): Operation
    {
        $parameter = new QueryParameter(key: 'tab');

        return new Post(parameters: new Parameters(['tab' => $tab === null ? $parameter : $parameter->withValue($tab)]));
    }
}
