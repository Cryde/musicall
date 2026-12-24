<?php

declare(strict_types=1);

namespace App\Validator\Publication;

use Symfony\Component\Validator\Constraint;

/** A label the slugger finds at least one letter or digit in, since a tag is known by its slug. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class SluggableTagLabel extends Constraint
{
    public string $message = 'publication.tag.label_no_letter_or_digit';
}
