<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\AiRecommendationKindEnum;
use App\Jobs\GenerateWeeklyCoachingReport;
use App\Jobs\SendPushNotification;
use App\Models\AiRecommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class GenerateWeeklyCoachingReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_persists_a_weekly_recommendation_from_structured_output(): void
    {
        Http::fake();

        $user = User::factory()->create();

        Prism::fake([
            StructuredResponseFake::make()
                ->withText('ignored')
                ->withStructured([
                    'summary' => 'Solid week, weight trending down 0.4 kg.',
                    'wins' => ['Hit protein target 5/7 days', 'Two strength sessions'],
                    'risks' => ['Sleep dipped Thursday + Friday'],
                    'next_week_focus' => ['Sleep ≥ 7h', 'Add one Z2 run', 'Hydrate before lunch'],
                    'meal_suggestions' => ['Salmon + quinoa bowl'],
                    'workout_plan' => ['Mon: full-body push', 'Wed: 30 min Z2 run'],
                    'sources' => ['https://example.com/sleep-tips'],
                ]),
        ]);

        (new GenerateWeeklyCoachingReport($user->id))->handle();

        $this->assertDatabaseCount('ai_recommendations', 1);

        $rec = AiRecommendation::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($rec);
        $this->assertSame(AiRecommendationKindEnum::Weekly, $rec->kind);
        $this->assertStringContainsString('Solid week', $rec->body_md);
        $this->assertStringContainsString('Sleep ≥ 7h', $rec->body_md);
        $this->assertSame(['https://example.com/sleep-tips'], $rec->sources);
    }

    #[Test]
    public function it_dispatches_a_push_notification_after_persisting_the_report(): void
    {
        Http::fake();
        Bus::fake();

        $user = User::factory()->create();

        Prism::fake([
            StructuredResponseFake::make()
                ->withText('ignored')
                ->withStructured([
                    'summary' => 'Solid week.',
                    'wins' => ['One'],
                    'risks' => ['Two'],
                    'next_week_focus' => ['Three'],
                    'meal_suggestions' => null,
                    'workout_plan' => null,
                    'sources' => null,
                ]),
        ]);

        (new GenerateWeeklyCoachingReport($user->id))->handle();

        Bus::assertDispatched(
            SendPushNotification::class,
            fn (SendPushNotification $job): bool => $job->userId === $user->id
                && $job->data['kind'] === AiRecommendationKindEnum::Weekly->value,
        );
    }

    #[Test]
    public function it_returns_silently_for_a_missing_user(): void
    {
        Prism::fake();

        (new GenerateWeeklyCoachingReport(99_999))->handle();

        $this->assertDatabaseCount('ai_recommendations', 0);
    }

    #[Test]
    public function it_marks_every_schema_property_as_required_for_openai_strict_mode(): void
    {
        $schema = (new GenerateWeeklyCoachingReport(1))->reportSchema()->toArray();

        $propertyNames = array_keys($schema['properties']);
        sort($propertyNames);

        $required = $schema['required'];
        sort($required);

        $this->assertSame(
            $propertyNames,
            $required,
            'OpenAI strict structured outputs require every property to appear in requiredFields.',
        );
    }

    #[Test]
    public function it_swallows_prism_errors_and_skips_persisting(): void
    {
        Http::fake();

        $user = User::factory()->create();

        // No fixtures queued → PrismFake throws when called.
        Prism::fake();

        (new GenerateWeeklyCoachingReport($user->id))->handle();

        $this->assertDatabaseCount('ai_recommendations', 0);
    }
}
