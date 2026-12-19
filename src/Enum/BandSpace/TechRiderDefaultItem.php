<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The items a new rider starts with, in order (#1090).
 *
 * A seed, not a schema: these are ordinary rows once created, free to be renamed, reordered or
 * deleted. They exist so a new rider is a prompt rather than a blank page, and each one uses the type
 * built for it: the contacts come from the roster, the plot, the patch list and the backline have
 * their editors, the catering is free text. Riders created earlier keep the items they were given.
 */
enum TechRiderDefaultItem: string implements TranslatableInterface
{
    case MembersAndContacts = 'members_and_contacts';
    case StagePlot = 'stage_plot';
    case PatchList = 'patch_list';
    case Backline = 'backline';
    case Catering = 'catering';

    /** The title it is seeded with, in the rider's language (#1498). The band's text from then on. */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::MembersAndContacts => 'band_space.tech_rider.default_item.members_and_contacts',
            self::StagePlot => 'band_space.tech_rider.default_item.stage_plot',
            self::PatchList => 'band_space.tech_rider.default_item.patch_list',
            self::Backline => 'band_space.tech_rider.default_item.backline',
            self::Catering => 'band_space.tech_rider.default_item.catering',
        }, [], null, $locale);
    }

    public function type(): TechRiderItemType
    {
        return match ($this) {
            self::MembersAndContacts => TechRiderItemType::Contacts,
            self::StagePlot => TechRiderItemType::StagePlot,
            self::PatchList => TechRiderItemType::PatchList,
            self::Backline => TechRiderItemType::Backline,
            self::Catering => TechRiderItemType::Text,
        };
    }
}
