<?php

declare(strict_types=1);

namespace App\Tests\Integration\Template;

use App\Tests\ApiTestCase;
use App\Twig\RoutingScriptExtension;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class RoutingScriptTest extends ApiTestCase
{
    public function test_the_page_loads_the_file_the_deploy_wrote(): void
    {
        $publicDir = sprintf('%s/routing-script-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($publicDir . '/js/fos_js_routes.js', 'fos.Router.setData({});');
        $container = self::getContainer();
        $container->set(RoutingScriptExtension::class, new RoutingScriptExtension($container->get(UrlGeneratorInterface::class), $publicDir, false));

        try {
            $this->client->request('GET', '/');
        } finally {
            $filesystem->remove($publicDir);
        }

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            sprintf('<script src="/js/fos_js_routes.js?v=%s" defer></script>', hash('xxh128', 'fos.Router.setData({});')),
            (string) $this->client->getResponse()->getContent(),
        );
    }

    /** What the deploy runs, with its default options, against the list PHP builds for a page. */
    public function test_the_dumped_file_holds_the_same_routes_as_the_list_php_builds(): void
    {
        $this->client->request('GET', '/js/routing?callback=fos.Router.setData');
        self::assertResponseIsSuccessful();
        $builtByPhp = $this->routerData((string) $this->client->getResponse()->getContent());

        $target = tempnam(sys_get_temp_dir(), 'fos_js_routes');
        try {
            $command = new CommandTester((new Application(self::$kernel))->find('fos:js-routing:dump'));
            $command->execute(['--target' => $target]);
            $command->assertCommandIsSuccessful();
            $dumped = $this->routerData((string) file_get_contents($target));
        } finally {
            unlink($target);
        }

        self::assertArrayHasKey('api_message_thread_meta_get_collection', $dumped['routes']);
        self::assertSame($builtByPhp['routes'], $dumped['routes']);
        self::assertSame($builtByPhp['base_url'], $dumped['base_url']);
        self::assertSame($builtByPhp['prefix'], $dumped['prefix']);
    }

    /** @return array{routes: array<string, mixed>, base_url: string, prefix: string} */
    private function routerData(string $script): array
    {
        self::assertSame(1, preg_match('~^(?:/\*\*/)?fos\.Router\.setData\((.*)\);$~s', $script, $matches));

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
