<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class MealEstimateControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_estimate_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/meals/estimate', ['description' => 'two eggs'])->assertUnauthorized();
    }

    #[Test]
    public function it_estimates_meal_items_from_a_description(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Scrambled eggs', 'grams' => 120, 'kcal_per_100g' => 148, 'protein_g_per_100g' => 10.5, 'carbs_g_per_100g' => 1.6, 'fat_g_per_100g' => 11, 'fiber_g_per_100g' => 0],
                ],
            ]),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/estimate', ['description' => 'two scrambled eggs'])
            ->assertOk()
            ->assertJsonPath('data.ai_available', true)
            ->assertJsonPath('data.items.0.name', 'Scrambled eggs')
            ->assertJsonPath('data.items.0.kcal_per_100g', 148);
    }

    #[Test]
    public function it_returns_an_empty_estimate_when_no_ai_key_is_configured(): void
    {
        config(['prism.providers.openai.api_key' => null]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/estimate', ['description' => 'two scrambled eggs'])
            ->assertOk()
            ->assertJsonPath('data.ai_available', false)
            ->assertJsonCount(0, 'data.items');
    }

    #[Test]
    public function it_requires_a_description(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/estimate', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('description');
    }
}
