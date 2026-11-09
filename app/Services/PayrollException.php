<?php

namespace App\Services;

/** A payroll action that was refused for a reason the user should read (amount too high, slip already paid ...). */
class PayrollException extends \RuntimeException
{
}
