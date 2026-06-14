<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class MealLabelScanControllerTest extends TestCase
{
    use RefreshDatabase;

    private function labelPhoto(): UploadedFile
    {
        return UploadedFile::fake()->image('label.jpg', 600, 800);
    }

    #[Test]
    public function the_scan_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])->assertUnauthorized();
    }

    #[Test]
    public function it_returns_per_100g_items_from_a_per_serving_label(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        // Printed per 30 g serving: scaling to per-100g multiplies by 100/30.
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Granola', 'basis' => 'per_serving', 'serving_size_g' => 30, 'kcal' => 140, 'protein_g' => 3, 'carbs_g' => 24, 'fat_g' => 4, 'fiber_g' => 2],
                ],
            ]),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])
            ->assertOk()
            ->assertJsonPath('data.ai_available', true)
            ->assertJsonPath('data.items.0.name', 'Granola')
            // 140 * 100/30 = 466.7 -> 467
            ->assertJsonPath('data.items.0.kcal_per_100g', 467)
            // grams defaults to the serving size
            ->assertJsonPath('data.items.0.grams', 30);

        $this->assertSame(1, AiUsage::query()->count());
    }

    #[Test]
    public function it_passes_through_a_per_100g_label_unchanged(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Whole milk', 'basis' => 'per_100g', 'serving_size_g' => 0, 'kcal' => 64, 'protein_g' => 3.2, 'carbs_g' => 4.8, 'fat_g' => 3.6, 'fiber_g' => 0],
                ],
            ]),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])
            ->assertOk()
            ->assertJsonPath('data.items.0.kcal_per_100g', 64)
            ->assertJsonPath('data.items.0.grams', 100);
    }

    #[Test]
    public function it_drops_an_unconvertible_label_rather_than_guess(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        // Per-serving with no gram weight (e.g. "per glass") cannot be normalized.
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Juice', 'basis' => 'per_serving', 'serving_size_g' => 0, 'kcal' => 110, 'protein_g' => 0, 'carbs_g' => 27, 'fat_g' => 0, 'fiber_g' => 0],
                ],
            ]),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // No usable item -> nothing metered.
        $this->assertSame(0, AiUsage::query()->count());
    }

    #[Test]
    public function it_returns_an_empty_scan_when_no_ai_key_is_configured(): void
    {
        config(['prism.providers.openai.api_key' => null]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])
            ->assertOk()
            ->assertJsonPath('data.ai_available', false)
            ->assertJsonCount(0, 'data.items');
    }

    #[Test]
    public function it_blocks_when_the_quota_is_reached_and_enforcement_is_on(): void
    {
        config([
            'prism.providers.openai.api_key' => 'test-key',
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.paid.estimations_limit' => 0,
        ]);

        // Comped clears the subscribed gate so the request reaches the quota check.
        $user = User::factory()->create(['subscription_comped_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/meals/scan-label', ['image' => $this->labelPhoto()])
            ->assertStatus(429);
    }

    #[Test]
    public function it_rejects_a_non_image_upload(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/meals/scan-label', ['image' => UploadedFile::fake()->create('label.pdf', 20, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('image');
    }
}
