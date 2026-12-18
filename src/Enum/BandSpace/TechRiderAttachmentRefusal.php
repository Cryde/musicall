<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Why a document item's file is named in the PDF rather than placed in it. The PDF prints the
 * reason in the rider's language, which it renders in (#1498).
 */
enum TechRiderAttachmentRefusal
{
    case NoFile;
    case Deleted;
    case NoVersion;
    case UnusableType;
    /** Larger than the cap by its version row, which gives the size to print. */
    case TooLarge;
    /** Larger than its version row said, found while copying it. */
    case TooLargeInStorage;
    case Missing;
    case NotPrepared;
    case Unreadable;
    case NotAPdf;
    case PasswordProtected;

    /**
     * @param array{size?: float} $parameters `size` in megabytes, for TooLarge
     */
    public function reason(TranslatorInterface $translator, array $parameters = []): string
    {
        return $translator->trans(match ($this) {
            self::NoFile => 'band_space.tech_rider.attachment.no_file_attached',
            self::Deleted => 'band_space.tech_rider.attachment.deleted',
            self::NoVersion => 'band_space.tech_rider.attachment.no_version',
            self::UnusableType => 'band_space.tech_rider.attachment.type_not_included',
            self::TooLarge => 'band_space.tech_rider.attachment.too_large_size',
            self::TooLargeInStorage => 'band_space.tech_rider.attachment.too_large',
            self::Missing => 'band_space.tech_rider.attachment.missing',
            self::NotPrepared => 'band_space.tech_rider.attachment.not_prepared',
            self::Unreadable => 'band_space.tech_rider.attachment.unreadable',
            self::NotAPdf => 'band_space.tech_rider.attachment.not_a_pdf',
            self::PasswordProtected => 'band_space.tech_rider.attachment.password_protected',
        }, $parameters);
    }

    /** What stands for the file's name when the item has no file at all. */
    public static function noFileName(TranslatorInterface $translator): string
    {
        return $translator->trans('band_space.tech_rider.attachment.no_file');
    }
}
