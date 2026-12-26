<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\RoutingScriptExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class RoutingScriptExtensionTest extends TestCase
{
    private const string BUILT_BY_PHP = '/js/routing?callback=fos.Router.setData';

    private string $publicDir;

    protected function setUp(): void
    {
        $this->publicDir = sprintf('%s/routing-script-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        (new Filesystem())->mkdir($this->publicDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->publicDir);
    }

    public function test_it_names_the_file_the_deploy_wrote(): void
    {
        $this->dump('fos.Router.setData({});');

        self::assertSame('/js/fos_js_routes.js?v=' . hash('xxh128', 'fos.Router.setData({});'), $this->url());
    }

    public function test_its_url_changes_with_the_routes_only(): void
    {
        $this->dump('fos.Router.setData({"routes":{}});');
        $before = $this->url();

        $this->dump('fos.Router.setData({"routes":{}});');
        self::assertSame($before, $this->url());

        $this->dump('fos.Router.setData({"routes":{"api_new":{}}});');
        self::assertNotSame($before, $this->url());
    }

    public function test_php_builds_the_list_without_the_file(): void
    {
        self::assertSame(self::BUILT_BY_PHP, $this->url());
    }

    public function test_php_builds_the_list_in_debug_even_with_the_file(): void
    {
        $this->dump('fos.Router.setData({});');

        self::assertSame(self::BUILT_BY_PHP, $this->url(debug: true));
    }

    private function dump(string $script): void
    {
        (new Filesystem())->dumpFile($this->publicDir . '/js/fos_js_routes.js', $script);
    }

    private function url(bool $debug = false): string
    {
        $routes = new RouteCollection();
        $routes->add('fos_js_routing_js', new Route('/js/routing.{_format}', ['_format' => 'js']));

        return (new RoutingScriptExtension(new UrlGenerator($routes, new RequestContext()), $this->publicDir, $debug))->url();
    }
}
