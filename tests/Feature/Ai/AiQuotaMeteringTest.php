<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Models\User;
use App\Services\Ai\FeatureUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class AiQuotaMeteringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['prism.providers.openai.api_key' => 'test-key']);
    }

    private function fakeMealEstimate(): void
    {
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Oatmeal', 'grams' => 80, 'kcal_per_100g' => 380, 'protein_g_per_100g' => 13, 'carbs_g_per_100g' => 67, 'fat_g_per_100g' => 7, 'fiber_g_per_100g' => 10],
                ],
            ]),
        ]);
    }

    private function fakeWorkoutSuggest(): void
    {
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['exercise_name' => 'Push-up', 'category' => 'strength', 'duration_min' => 10, 'reps' => 12, 'rationale' => 'upper body'],
                ],
            ]),
        ]);
    }

    private function conversationWithPendingUserMessage(User $user): CoachConversation
    {
        $conversation = CoachConversation::query()->create(['user_id' => $user->id, 'title' => 'Test']);
        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'How am I doing this week?',
        ]);

        return $conversation;
    }

    private function seedUsage(User $user, AiFeatureEnum $feature, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            AiUsage::factory()->feature($feature)->create([
                'user_id' => $user->id,
                'usage_period' => now()->format('Y-m'),
                'request_fingerprint' => 'seed-'.$feature->value.'-'.$i,
            ]);
        }
    }

    /*
     * ----- Coach (web reply-stream; also the API stream controller) -----
     */

    #[Test]
    public function it_records_one_coach_usage_after_a_successful_stream(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);
        Prism::fake([TextResponseFake::make()->withText('Keep hydrating.')]);

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));
        $response->assertOk();
        // Reading the streamed body runs the response closure (where metering happens).
        $response->streamedContent();

        $this->assertSame(1, AiUsage::query()->where('feature', AiFeatureEnum::CoachMessage->value)->count());
    }

    #[Test]
    public function it_does_not_record_a_coach_usage_when_generation_fails(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);
        // No fake responses queued: the agent's Prism call throws, hitting the controller's catch.
        Prism::fake([]);

        $this->actingAs($user)->post(route('coach.reply_stream', $conversation))->assertOk();

        $this->assertSame(0, AiUsage::query()->count());
    }

    #[Test]
    public function it_does_not_record_again_when_the_turn_is_already_answered(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);
        Prism::fake([TextResponseFake::make()->withText('First reply.')]);

        $this->actingAs($user)->post(route('coach.reply_stream', $conversation))->streamedContent();
        // Second hit: the last message is now the assistant reply, so nothing regenerates.
        $this->actingAs($user)->post(route('coach.reply_stream', $conversation))->streamedContent();

        $this->assertSame(1, AiUsage::query()->where('feature', AiFeatureEnum::CoachMessage->value)->count());
    }

    #[Test]
    public function it_blocks_the_coach_stream_with_429_when_enforced_and_over_limit(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.free.coach_messages_limit' => 1,
        ]);
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::CoachMessage, 1);
        $conversation = $this->conversationWithPendingUserMessage($user);
        Prism::fake([TextResponseFake::make()->withText('should not generate')]);

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));

        $response->assertStatus(429)->assertJsonPath('feature', AiFeatureEnum::CoachMessage->value);
        $this->assertSame(0, CoachMessage::query()->where('role', 'assistant')->count());
    }

    #[Test]
    public function it_does_not_block_the_coach_stream_when_enforcement_is_off(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => false,
            'heartbeat.subscriptions.free.coach_messages_limit' => 1,
        ]);
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::CoachMessage, 5);
        $conversation = $this->conversationWithPendingUserMessage($user);
        Prism::fake([TextResponseFake::make()->withText('still answered')]);

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));
        $response->assertOk();
        $response->streamedContent();

        $this->assertSame(1, CoachMessage::query()->where('role', 'assistant')->count());
    }

    /*
     * ----- Meals (web Volt + API) -----
     */

    #[Test]
    public function it_records_a_meal_estimate_usage_on_the_web_on_success(): void
    {
        $this->fakeMealEstimate();
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->set('description', 'a bowl of oatmeal')
            ->call('estimate')
            ->assertHasNoErrors();

        $this->assertSame(1, AiUsage::query()->where('feature', AiFeatureEnum::MealEstimate->value)->count());
    }

    #[Test]
    public function it_soft_blocks_the_web_meal_estimate_when_enforced_and_over_limit(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.free.estimations_limit' => 1,
        ]);
        $this->fakeMealEstimate();
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::MealEstimate, 1);
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->set('description', 'a bowl of oatmeal')
            ->call('estimate')
            ->assertSet('estimateError', __('You\'ve reached your free AI limit for this month. Upgrade to Pro for unlimited AI.'))
            ->assertSet('items', []);

        // The seeded row is the only usage — the blocked call neither ran AI nor metered.
        $this->assertSame(1, AiUsage::query()->count());
    }

    #[Test]
    public function it_does_not_block_the_web_meal_estimate_when_enforcement_is_off(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => false,
            'heartbeat.subscriptions.free.estimations_limit' => 1,
        ]);
        $this->fakeMealEstimate();
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::MealEstimate, 3);
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->set('description', 'a bowl of oatmeal')
            ->call('estimate')
            ->assertSet('estimateError', null);

        // 3 seeded + this successful (fail-open) call.
        $this->assertSame(4, AiUsage::query()->count());
    }

    #[Test]
    public function it_records_a_meal_estimate_usage_via_the_api_on_success(): void
    {
        $this->fakeMealEstimate();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/estimate', ['description' => 'two scrambled eggs'])->assertOk();

        $this->assertSame(1, AiUsage::query()->where('feature', AiFeatureEnum::MealEstimate->value)->count());
    }

    #[Test]
    public function the_api_returns_429_with_the_quota_body_when_enforced_grandfathered_and_over_limit(): void
    {
        // Grandfathered so the Apple-only `subscribed` middleware passes through to the quota gate
        // (the documented transitional dual-path until the Phase D middleware cutover).
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.grandfather_before' => now()->addYear()->toDateString(),
            'heartbeat.subscriptions.free.estimations_limit' => 1,
        ]);
        $this->fakeMealEstimate();
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::MealEstimate, 1);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/meals/estimate', ['description' => 'two scrambled eggs'])
            ->assertStatus(429)
            ->assertJsonPath('feature', AiFeatureEnum::MealEstimate->value)
            ->assertJsonStructure(['feature', 'used', 'limit', 'reset_at', 'upgrade_url']);
    }

    /*
     * ----- Workouts (web Volt) — pooled with meal estimates -----
     */

    #[Test]
    public function it_records_a_workout_suggest_usage_pooled_with_estimations(): void
    {
        $user = User::factory()->create();
        $this->seedUsage($user, AiFeatureEnum::MealEstimate, 1);
        $this->fakeWorkoutSuggest();
        $this->actingAs($user);

        Volt::test('pages.workouts.index')
            ->set('focus', '30 min full body')
            ->call('suggest')
            ->assertHasNoErrors();

        // Meal + workout share the estimations pool.
        $this->assertSame(2, app(FeatureUsageService::class)
            ->countThisPeriod($user, AiFeatureEnum::WorkoutSuggest));
    }
}
