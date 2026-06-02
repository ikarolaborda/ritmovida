<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\FeatureUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FeatureUsageServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): FeatureUsageService
    {
        return new FeatureUsageService;
    }

    #[Test]
    public function it_counts_pooled_uses_in_the_current_period(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');
        $service->recordUsage($user, AiFeatureEnum::WorkoutSuggest, 'b');
        $service->recordUsage($user, AiFeatureEnum::CoachMessage, 'c');

        // Meal + workout share the estimations pool, so each sees both.
        $this->assertSame(2, $service->countThisPeriod($user, AiFeatureEnum::MealEstimate));
        $this->assertSame(2, $service->countThisPeriod($user, AiFeatureEnum::WorkoutSuggest));
        // The coach has its own pool.
        $this->assertSame(1, $service->countThisPeriod($user, AiFeatureEnum::CoachMessage));
    }

    #[Test]
    public function it_scopes_the_count_to_the_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = $this->service();

        $service->recordUsage($other, AiFeatureEnum::MealEstimate, 'x');

        $this->assertSame(0, $service->countThisPeriod($user, AiFeatureEnum::MealEstimate));
    }

    #[Test]
    public function it_does_not_count_uses_from_a_previous_month(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $this->travelTo(now()->startOfMonth()->subDay());
        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'last-month');
        $this->travelBack();

        $this->assertSame(0, $service->countThisPeriod($user, AiFeatureEnum::MealEstimate));
    }

    #[Test]
    public function it_dedupes_a_repeated_fingerprint_within_the_period(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'same-fingerprint');
        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'same-fingerprint');

        $this->assertSame(1, AiUsage::query()->count());
        $this->assertSame(1, $service->countThisPeriod($user, AiFeatureEnum::MealEstimate));
    }

    #[Test]
    public function it_records_distinct_fingerprints_separately(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'one');
        $service->recordUsage($user, AiFeatureEnum::MealEstimate, 'two');

        $this->assertSame(2, $service->countThisPeriod($user, AiFeatureEnum::MealEstimate));
    }

    #[Test]
    public function null_fingerprints_never_collide(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $service->recordUsage($user, AiFeatureEnum::CoachMessage, null);
        $service->recordUsage($user, AiFeatureEnum::CoachMessage, null);

        $this->assertSame(2, $service->countThisPeriod($user, AiFeatureEnum::CoachMessage));
    }

    #[Test]
    public function the_same_input_in_a_later_window_is_not_permanently_suppressed(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $first = $service->retryFingerprint(AiFeatureEnum::MealEstimate, $user, 'two eggs');
        $this->travelTo(now()->addMinutes(5));
        $later = $service->retryFingerprint(AiFeatureEnum::MealEstimate, $user, 'two eggs');
        $this->travelBack();

        $this->assertNotSame($first, $later);
    }

    #[Test]
    public function a_coach_turn_fingerprint_is_stable_per_turn_but_distinct_across_turns(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $this->assertSame(
            $service->turnFingerprint(AiFeatureEnum::CoachMessage, 42),
            $service->turnFingerprint(AiFeatureEnum::CoachMessage, 42),
        );
        $this->assertNotSame(
            $service->turnFingerprint(AiFeatureEnum::CoachMessage, 42),
            $service->turnFingerprint(AiFeatureEnum::CoachMessage, 43),
        );
    }
}
