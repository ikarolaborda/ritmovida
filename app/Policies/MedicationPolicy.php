<?php

declare(strict_types=1);

namespace App\Policies;

use App\Policies\Concerns\OwnedByUser;

class MedicationPolicy
{
    use OwnedByUser;
}
