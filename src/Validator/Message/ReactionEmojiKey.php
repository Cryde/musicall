<?php declare(strict_types=1);

namespace App\Validator\Message;

use Symfony\Component\Validator\Constraint;

/** A reaction key naming exactly one emoji, see ReactionEmoji (#1477). */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class ReactionEmojiKey extends Constraint
{
    public string $message = 'band_space.chat.reaction_unknown';
}
