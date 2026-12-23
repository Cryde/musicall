<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The categories « Créer les catégories par défaut » creates, in order. A seed, not a schema: once
 * created they are ordinary rows, free to be renamed, reordered or deleted.
 */
enum FinanceDefaultCategory: string implements TranslatableInterface
{
    case Studio = 'studio';
    case Mixing = 'mixing';
    case MusicVideos = 'music_videos';
    case Communication = 'communication';
    case Live = 'live';
    case Gear = 'gear';
    case VisualIdentity = 'visual_identity';
    case Distribution = 'distribution';

    /** The name it is created with, in the request's language (#1566). The band's text from then on. */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Studio => 'band_space.finance.default_category.studio',
            self::Mixing => 'band_space.finance.default_category.mixing',
            self::MusicVideos => 'band_space.finance.default_category.music_videos',
            self::Communication => 'band_space.finance.default_category.communication',
            self::Live => 'band_space.finance.default_category.live',
            self::Gear => 'band_space.finance.default_category.gear',
            self::VisualIdentity => 'band_space.finance.default_category.visual_identity',
            self::Distribution => 'band_space.finance.default_category.distribution',
        }, [], null, $locale);
    }
}
