<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/** The script giving Routing.generate() its list of API routes: the file each deploy writes (deploy.php). */
final readonly class RoutingScriptExtension
{
    /** Under public/, where `fos:js-routing:dump` writes by default. */
    private const string DUMPED_SCRIPT = '/js/fos_js_routes.js';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%kernel.project_dir%/public')]
        private string $publicDir,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    /**
     * PHP builds the list instead when there is no file, and in debug, where a file left by a manual dump would
     * hide a new route. The version follows the content, so a browser never runs new code with an old list.
     */
    #[AsTwigFunction('routing_script_url')]
    public function url(): string
    {
        $dumpedScript = $this->publicDir . self::DUMPED_SCRIPT;
        if ($this->debug || !is_file($dumpedScript)) {
            return $this->urlGenerator->generate('fos_js_routing_js', ['callback' => 'fos.Router.setData']);
        }

        return self::DUMPED_SCRIPT . '?v=' . hash_file('xxh128', $dumpedScript);
    }
}
