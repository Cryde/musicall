<?php

declare(strict_types=1);

namespace App\Enum\Message;

/** What a poll of the band chat asks (#1644). Every answer has a text label whatever the kind. */
enum ChatPollKind: string
{
    case Question = 'question';

    /** « On fait ça quand ? » (#1646): the answers are slots, and those kept go to the agenda. */
    case Dates = 'dates';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
