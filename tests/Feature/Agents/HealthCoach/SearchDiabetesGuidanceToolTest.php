<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\SearchDiabetesGuidanceTool;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SearchDiabetesGuidanceToolTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_retrieves_cited_guidance_for_the_profile_diabetes_type(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'is_diabetic' => true,
            'diabetes_type' => 'type_1',
        ]);

        $payload = json_decode(
            (new SearchDiabetesGuidanceTool($user))()->handle('exercise ketones active insulin', 3),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('type_1', $payload['diabetes_type']);
        $this->assertSame('type-1-exercise-safety', $payload['results'][0]['id']);
        $this->assertNotEmpty($payload['results'][0]['sources'][0]['url']);
        $this->assertStringContainsString('Do not recommend medication', $payload['medication_boundary']);
    }
}
