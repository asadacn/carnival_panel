<?php

namespace App\Services;

/**
 * A bill or payment that the billing rules refuse (duplicate month, overpayment ...).
 * The message is written for staff and is safe to show as is.
 */
class DueBillException extends \RuntimeException
{
    /** @var string form field the problem belongs to */
    public $field;

    public function __construct(string $message, string $field = 'message')
    {
        parent::__construct($message);
        $this->field = $field;
    }
}
