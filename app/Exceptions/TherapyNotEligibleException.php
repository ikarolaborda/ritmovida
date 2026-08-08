<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Services\Therapy\TherapyEligibility;
use RuntimeException;

class TherapyNotEligibleException extends RuntimeException
{
    public function __construct(public readonly TherapyEligibility $eligibility)
    {
        parent::__construct('The user is not eligible to book a therapy session.');
    }
}
