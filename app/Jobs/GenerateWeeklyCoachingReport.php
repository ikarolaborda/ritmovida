<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Agents\HealthCoach\HealthCoachAgent;
use App\Enums\AiRecommendationKindEnum;
use App\Models\AiRecommendation;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Run weekly per user. Builds a structured "wins / risks / next-week-focus"
 * report by letting the model call the same tools the chat agent uses, then
 * persists the structured output as an `AiRecommendation` of kind `weekly`.
 */
final class GenerateWeeklyCoachingReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(public readonly int $userId) {}

    public function handle(): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $agent = new HealthCoachAgent($user);

        $schema = $this->reportSchema();

        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-4o-mini');
        $maxSteps = (int) config('heartbeat.coach.max_tool_steps', 6);

        try {
            $response = Prism::structured()
                ->using($provider, $model)
                ->withSystemPrompt($agent->systemPrompt())
                ->withSchema($schema)
                ->withTools($agent->tools())
                ->withMaxSteps(max(3, $maxSteps))
                ->withPrompt('Produce my weekly coaching report. Pull my measurements, daily logs, meals, workouts, and goals via the tools before drafting. Cite at most 3 web sources. Respond in Brazilian Portuguese (pt-BR).')
                ->asStructured();
        } catch (\Throwable $exception) {
            Log::error('coach.weekly_report_failed', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        $structured = $response->structured ?? [];

        if ($structured === []) {
            Log::warning('coach.weekly_report_empty', ['user_id' => $user->id]);

            return;
        }

        $recommendation = AiRecommendation::query()->create([
            'user_id' => $user->id,
            'kind' => AiRecommendationKindEnum::Weekly->value,
            'title' => 'Weekly review · '.now()->format('Y-m-d'),
            'body_md' => $this->renderMarkdown($structured),
            'generated_at' => now(),
            'tool_calls' => collect($response->toolCalls ?? [])
                ->map(fn ($call): array => [
                    'name' => $call->name ?? null,
                    'arguments' => $call->arguments ?? null,
                ])
                ->all(),
            'sources' => $structured['sources'] ?? [],
        ]);

        // Best-effort nudge; a push failure must never fail report generation.
        SendPushNotification::dispatch(
            $user->id,
            __('Your weekly review is ready'),
            Str::limit((string) ($structured['summary'] ?? ''), 140),
            ['kind' => AiRecommendationKindEnum::Weekly->value, 'recommendation_id' => $recommendation->id],
        )->afterCommit();
    }

    /**
     * Structured-output schema for the weekly report.
     *
     * OpenAI strict structured outputs require every property to appear in
     * requiredFields; genuinely-optional arrays are marked nullable so the
     * model may return null for them.
     */
    public function reportSchema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'weekly_report',
            description: "Structured weekly review of the user's health data.",
            properties: [
                new StringSchema('summary', '2-3 sentence overview of the week.'),
                new ArraySchema(
                    name: 'wins',
                    description: 'Concrete things that went well this week.',
                    items: new StringSchema('win', 'A single win.'),
                ),
                new ArraySchema(
                    name: 'risks',
                    description: 'Concrete risks or off-track trends.',
                    items: new StringSchema('risk', 'A single risk.'),
                ),
                new ArraySchema(
                    name: 'next_week_focus',
                    description: '3-5 prioritized focus items for next week.',
                    items: new StringSchema('focus', 'A single focus item.'),
                ),
                new ArraySchema(
                    name: 'meal_suggestions',
                    description: 'Concrete meal ideas aligned with the focus items.',
                    items: new StringSchema('suggestion', 'A meal suggestion.'),
                    nullable: true,
                ),
                new ArraySchema(
                    name: 'workout_plan',
                    description: 'Day-by-day workout outline for the upcoming week.',
                    items: new StringSchema('day', 'A single training day description (e.g. "Mon: 30 min Z2 run").'),
                    nullable: true,
                ),
                new ArraySchema(
                    name: 'sources',
                    description: 'URLs cited from web search, if any.',
                    items: new StringSchema('url', 'Fully-qualified URL.'),
                    nullable: true,
                ),
            ],
            requiredFields: ['summary', 'wins', 'risks', 'next_week_focus', 'meal_suggestions', 'workout_plan', 'sources'],
        );
    }

    /**
     * @param  array<string, mixed>  $structured
     */
    private function renderMarkdown(array $structured): string
    {
        $sections = [];

        if (! empty($structured['summary'])) {
            $sections[] = '## '.__('Summary')."\n\n".$structured['summary'];
        }

        foreach (['wins' => __('Wins'), 'risks' => __('Risks'), 'next_week_focus' => __('Next week focus'), 'meal_suggestions' => __('Meal suggestions'), 'workout_plan' => __('Workout plan')] as $key => $heading) {
            if (empty($structured[$key])) {
                continue;
            }
            $sections[] = "## {$heading}\n\n".collect($structured[$key])
                ->map(fn ($item): string => '- '.(string) $item)
                ->implode("\n");
        }

        if (! empty($structured['sources'])) {
            $sections[] = '## '.__('Sources')."\n\n".collect($structured['sources'])
                ->map(fn ($url): string => '- '.$url)
                ->implode("\n");
        }

        return implode("\n\n", $sections);
    }
}
