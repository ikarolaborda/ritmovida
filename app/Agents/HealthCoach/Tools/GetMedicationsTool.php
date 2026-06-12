<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\Medication;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetMedicationsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_medications')
            ->for("Return the user's active medications, hormonal therapies, and supplements (name, category, active substance, dose, form, posology). Use this to account for treatments that affect body composition, metabolism, or weight.")
            ->using(fn (): string => $this->guard('get_medications', function (): string {
                $medications = Medication::query()
                    ->where('user_id', $this->user->id)
                    ->active()
                    ->orderBy('category')
                    ->orderBy('name')
                    ->get()
                    ->map(fn (Medication $m): array => [
                        'name' => $m->name,
                        'category' => $m->category?->value,
                        'active_substance' => $m->dci,
                        'dose' => $m->dose,
                        'form' => $m->form,
                        'posology' => $m->posology,
                        'started_on' => $m->started_on?->toDateString(),
                    ])
                    ->all();

                return json_encode([
                    'count' => count($medications),
                    'medications' => $medications,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
