<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Enums\CoachMemoryKindEnum;
use App\Models\User;
use App\Services\Coach\CoachMemoryService;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class RememberAboutUserTool
{
    use GuardsToolFailures;

    public function __construct(
        private readonly User $user,
        private readonly CoachMemoryService $memories = new CoachMemoryService,
    ) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('remember_about_user')
            ->for('Remember a DURABLE fact about THIS user so you can recall it in future conversations — a lasting preference, goal, medical condition/allergy, dietary constraint, or standing instruction. Do NOT store transient chit-chat, figures already in their logs, or sensitive facts the user did not explicitly state. Use the user’s own words and keep it concise.')
            ->withStringParameter('content', 'The durable fact, self-contained. e.g. "Allergic to penicillin", "Wants to run a 10k by September", "Prefers vegetarian meals".')
            ->withStringParameter('kind', 'Category: one of preference, goal, condition, fact, instruction, dislike.')
            ->using(fn (string $content, string $kind): string => $this->guard('remember_about_user', function () use ($content, $kind): string {
                $resolved = CoachMemoryKindEnum::tryFrom(mb_strtolower(trim($kind))) ?? CoachMemoryKindEnum::Fact;

                $memory = $this->memories->remember(
                    $this->user,
                    $content,
                    $resolved,
                    $this->salienceFor($resolved),
                );

                return json_encode([
                    'remembered' => true,
                    'id' => $memory->id,
                    'kind' => $resolved->value,
                ], JSON_THROW_ON_ERROR);
            }));
    }

    /**
     * Salience is derived from the kind, not taken from the model, so the coach can't inflate the
     * importance of trivia. Safety-relevant kinds rank highest.
     */
    private function salienceFor(CoachMemoryKindEnum $kind): int
    {
        return match ($kind) {
            CoachMemoryKindEnum::Condition, CoachMemoryKindEnum::Instruction => 5,
            CoachMemoryKindEnum::Goal => 4,
            CoachMemoryKindEnum::Preference, CoachMemoryKindEnum::Dislike => 3,
            CoachMemoryKindEnum::Fact => 2,
        };
    }
}
