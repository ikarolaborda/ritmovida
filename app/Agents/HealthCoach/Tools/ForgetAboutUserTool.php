<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\User;
use App\Services\Coach\CoachMemoryService;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class ForgetAboutUserTool
{
    use GuardsToolFailures;

    public function __construct(
        private readonly User $user,
        private readonly CoachMemoryService $memories = new CoachMemoryService,
    ) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('forget_about_user')
            ->for('Mark a fact you previously remembered as NO LONGER TRUE — e.g. the user changed a goal or corrected you. Provide the fact worded as you previously stored it.')
            ->withStringParameter('content', 'The fact to forget, worded as previously remembered.')
            ->using(fn (string $content): string => $this->guard('forget_about_user', fn (): string => json_encode([
                'forgotten' => $this->memories->forgetByContent($this->user, $content),
            ], JSON_THROW_ON_ERROR)));
    }
}
