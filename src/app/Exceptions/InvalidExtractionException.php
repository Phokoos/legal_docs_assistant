<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidExtractionException extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Claude returned invalid contract metadata: '.implode(' ', $errors));
    }
}
