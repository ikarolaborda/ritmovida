<?php

declare(strict_types=1);

namespace Tests\Unit\Agents\HealthCoach;

use App\Agents\HealthCoach\HealthCoachAgent;
use App\Models\CoachMemory;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HealthCoachAgentMemoryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_system_prompt_injects_this_users_memory_and_never_another_users(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        CoachMemory::factory()->for($alice)->create(['content' => 'Alice trains fasted in the morning']);

        $bob = User::factory()->create(['name' => 'Bob']);
        CoachMemory::factory()->for($bob)->create(['content' => 'Bob is recovering from a knee injury']);

        $alicePrompt = (new HealthCoachAgent($alice))->systemPrompt();

        $this->assertStringContainsString('Alice trains fasted in the morning', $alicePrompt);
        $this->assertStringNotContainsString('Bob is recovering from a knee injury', $alicePrompt);
    }

    #[Test]
    public function the_injected_memory_block_is_bounded_regardless_of_how_much_is_stored(): void
    {
        $user = User::factory()->create(['name' => 'Cara']);
        CoachMemory::factory()->count(60)->for($user)->create([
            'content' => str_repeat('a very long remembered fact ', 20),
        ]);

        $prompt = (new HealthCoachAgent($user))->systemPrompt();

        // Each recalled memory renders as one "- [kind] ..." bullet; recall caps at 20.
        $this->assertLessThanOrEqual(20, substr_count($prompt, "\n- ["));
    }

    #[Test]
    public function the_system_prompt_omits_the_memory_block_when_there_is_nothing_to_remember(): void
    {
        $user = User::factory()->create();

        $prompt = (new HealthCoachAgent($user))->systemPrompt();

        // The injected block header carries the user's name; the static guidance text does not.
        $this->assertStringNotContainsString('## What you remember about '.$user->name, $prompt);
    }

    #[Test]
    public function diabetes_tools_and_the_diagnosed_type_are_injected_only_for_enabled_profiles(): void
    {
        $diabeticUser = User::factory()->create();
        Profile::factory()->for($diabeticUser)->create([
            'is_diabetic' => true,
            'diabetes_type' => 'gestational',
        ]);

        $diabeticAgent = new HealthCoachAgent($diabeticUser);
        $diabeticToolNames = array_map(fn ($tool): string => $tool->name(), $diabeticAgent->tools());

        $this->assertContains('get_blood_glucose_readings', $diabeticToolNames);
        $this->assertContains('search_diabetes_guidance', $diabeticToolNames);
        $this->assertStringContainsString('Clinician-supplied diabetes type: gestational', $diabeticAgent->systemPrompt());

        $otherToolNames = array_map(
            fn ($tool): string => $tool->name(),
            (new HealthCoachAgent(User::factory()->create()))->tools(),
        );

        $this->assertNotContains('get_blood_glucose_readings', $otherToolNames);
        $this->assertNotContains('search_diabetes_guidance', $otherToolNames);
    }
}
