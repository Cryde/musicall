<?php

declare(strict_types=1);

namespace App\Locale;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The absolute address of a page of the site, in the current locale: in an email, its recipient's. A page with one
 * address for every locale, as those under `/user/`, takes no prefix: append its path to `site_origin` instead.
 */
readonly class SiteUrl
{
    public function __construct(
        private LocalizedPath $localizedPath,
        private TranslatorInterface $translator,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $siteOrigin,
    ) {
    }

    #[AsTwigFunction('site_url')]
    public function of(string $defaultLocalePath): string
    {
        return $this->siteOrigin . $this->localizedPath->inLocale($defaultLocalePath, $this->translator->getLocale());
    }
}
