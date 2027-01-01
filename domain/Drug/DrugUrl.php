<?php

declare(strict_types=1);

namespace Domain\Drug;

use Courage\CoString;
use Domain\Exception\InvalidArgumentException;

class DrugUrl extends CoString
{
    public function __construct(string $value)
    {
        if ($value !== '' && !parse_url($value, PHP_URL_SCHEME)) {
            throw new InvalidArgumentException();
        }

        parent::__construct($value);
    }
}
