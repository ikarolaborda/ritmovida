<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\ForgetAboutUserTool;
use App\Agents\HealthCoach\Tools\GetActiveGoalsTool;
use App\Agents\HealthCoach\Tools\GetBloodGlucoseReadingsTool;
use App\Agents\HealthCoach\Tools\GetDailyLogsTool;
use App\Agents\HealthCoach\Tools\GetEnergyBalanceHistoryTool;
use App\Agents\HealthCoach\Tools\GetMealSummaryTool;
use App\Agents\HealthCoach\Tools\GetMedicationsTool;
use App\Agents\HealthCoach\Tools\GetRecentMeasurementsTool;
use App\Agents\HealthCoach\Tools\GetVitalsTool;
use App\Agents\HealthCoach\Tools\GetWorkoutSummaryTool;
use App\Agents\HealthCoach\Tools\LogRecommendationTool;
use App\Agents\HealthCoach\Tools\RememberAboutUserTool;
use App\Agents\HealthCoach\Tools\SearchDiabetesGuidanceTool;
use App\Agents\HealthCoach\Tools\SearchWebTool;
use App\Models\CoachConversation;
use App\Models\CoachMemory;
use App\Models\CoachMessage;
use App\Models\User;
use App\Services\Coach\CoachMemoryService;
use Generator;
use Illuminate\Support\Facades\File;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Streaming\Events\TextDeltaEvent;
use Prism\Prism\Streaming\Events\ToolCallEvent;
use Prism\Prism\Text\PendingRequest;
use Prism\Prism\Text\Response;
use Prism\Prism\Tool as BaseTool;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\UserMessage;

/**
 * Entrypoint for the embedded Heartbeat health coach.
 *
 * The agent assembles the per-user tool set, hydrates a Prism `PendingRequest`
 * with the conversation history, and exposes both a blocking `respond()` call
 * and a `stream()` generator for the Livewire UI.
 */
final class HealthCoachAgent
{
    public function __construct(
        private readonly User $user,
        private readonly ?string $locale = null,
    ) {}

    /**
     * Synchronous round-trip — returns the final Prism response after any tool
     * calls have resolved.
     */
    public function respond(CoachConversation $conversation, string $userMessage): Response
    {
        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $userMessage,
        ]);

        $response = $this->pendingRequest($conversation)->asText();

        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => (string) $response->text,
            'tool_calls' => $this->normalizeToolCalls($response),
        ]);

        $conversation->touch();

        return $response;
    }

    /**
     * Token-level streaming variant used by the chat UI.
     *
     * @return Generator<int, string>
     */
    /**
     * Stream the assistant reply for a conversation whose latest user message
     * has already been persisted (the chat component records it up-front so the
     * UI can echo it immediately). Persists the assistant message on completion.
     */
    public function streamReply(CoachConversation $conversation): Generator
    {
        $buffer = '';
        $toolCalls = [];

        foreach ($this->pendingRequest($conversation)->asStream() as $event) {
            if ($event instanceof TextDeltaEvent && $event->delta !== '') {
                $buffer .= $event->delta;
                yield $event->delta;
            }

            if ($event instanceof ToolCallEvent) {
                $toolCalls[] = [
                    'name' => $event->toolCall->name,
                    'arguments' => $event->toolCall->arguments,
                ];
            }
        }

        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $buffer,
            'tool_calls' => $toolCalls,
        ]);

        $conversation->touch();
    }

    private function pendingRequest(CoachConversation $conversation): PendingRequest
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-4o-mini');
        $maxSteps = (int) config('heartbeat.coach.max_tool_steps', 6);

        return Prism::text()
            ->using($provider, $model)
            ->withSystemPrompt($this->systemPrompt())
            ->withTools($this->tools())
            ->withMaxSteps($maxSteps)
            ->withMessages($this->historyMessages($conversation));
    }

    /**
     * @return array<int, BaseTool>
     */
    public function tools(): array
    {
        $tools = [
            (new SearchWebTool)(),
            (new GetRecentMeasurementsTool($this->user))(),
            (new GetVitalsTool($this->user))(),
            (new GetDailyLogsTool($this->user))(),
            (new GetMealSummaryTool($this->user))(),
            (new GetWorkoutSummaryTool($this->user))(),
            (new GetActiveGoalsTool($this->user))(),
            (new GetEnergyBalanceHistoryTool($this->user))(),
            (new GetMedicationsTool($this->user))(),
            (new LogRecommendationTool($this->user))(),
            (new RememberAboutUserTool($this->user))(),
            (new ForgetAboutUserTool($this->user))(),
        ];

        if ($this->user->profile?->is_diabetic && $this->user->profile->diabetes_type !== null) {
            $tools[] = (new GetBloodGlucoseReadingsTool($this->user))();
            $tools[] = (new SearchDiabetesGuidanceTool($this->user))();
        }

        return $tools;
    }

    public function systemPrompt(): string
    {
        $base = File::get(resource_path('agents/health-coach.system.md'));
        $profile = $this->user->profile;

        $profileBlock = collect([
            'Name' => $this->user->name,
            'Sex' => $profile?->sex?->value,
            'DOB' => $profile?->dob?->toDateString(),
            'Height (cm)' => $profile?->height_cm,
            'Activity level' => $profile?->activity_level?->value,
            'Diabetes tracking enabled' => $profile?->is_diabetic ? 'yes' : 'no',
            'Clinician-supplied diabetes type' => $profile?->diabetes_type?->value,
            'Target weight (kg)' => $profile?->target_weight_g ? round($profile->target_weight_g / 1000, 1) : null,
            'Daily calorie target (kcal)' => $profile?->target_calories_kcal,
            'Timezone' => $profile?->timezone,
        ])
            ->filter(fn ($value): bool => $value !== null && $value !== '')
            ->map(fn ($value, string $label): string => "- {$label}: {$value}")
            ->implode("\n");

        return $base
            ."\n\n## Language\n\n".$this->languageDirective()
            ."\n\n## User profile\n\n".($profileBlock !== '' ? $profileBlock : '- (profile not yet filled in — encourage them to do so on /profile)')
            .$this->memoryBlock();
    }

    /**
     * The API may supply a per-request language. Web and background callers
     * keep the member's saved preference and application fallback.
     */
    private function languageDirective(): string
    {
        $locale = $this->locale ?? ($this->user->locale ?: app()->getLocale());

        $language = match (true) {
            str_starts_with($locale, 'pt') => 'Brazilian Portuguese (pt-BR)',
            str_starts_with($locale, 'nl') => 'Belgian Dutch (Flemish, nl-BE)',
            str_starts_with($locale, 'es') => 'Spanish',
            default => 'English',
        };

        return "Always reply in {$language}, even if the user writes in another language.";
    }

    /**
     * Long-term, cross-conversation memory of durable facts about this user. Bounded and recalled
     * by salience/recency; labelled as possibly stale so the coach reconfirms anything important.
     */
    private function memoryBlock(): string
    {
        $memories = (new CoachMemoryService)->recallFor($this->user);

        if ($memories->isEmpty()) {
            return '';
        }

        $lines = $memories
            ->map(fn (CoachMemory $memory): string => '- ['.$memory->kind->value.'] '.$memory->content)
            ->implode("\n");

        return "\n\n## What you remember about {$this->user->name}\n\n"
            ."(Long-term notes from past conversations — use if still true; reconfirm anything medically or behaviourally important, and call `forget_about_user` if the user says it has changed.)\n\n"
            .$lines;
    }

    /**
     * @return array<int, AssistantMessage|UserMessage>
     */
    private function historyMessages(CoachConversation $conversation): array
    {
        return $conversation
            ->messages()
            ->limit(40)
            ->get()
            ->map(fn (CoachMessage $message) => $message->role === 'assistant'
                ? new AssistantMessage($message->content)
                : new UserMessage($message->content))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeToolCalls(Response $response): array
    {
        $calls = [];

        foreach ($response->steps as $step) {
            foreach ($step->toolCalls ?? [] as $call) {
                $calls[] = [
                    'name' => $call->name ?? null,
                    'arguments' => $call->arguments ?? null,
                ];
            }
        }

        return $calls;
    }
}
