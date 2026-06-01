<?php

declare(strict_types=1);

namespace Tests\Unit\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\ForgetAboutUserTool;
use App\Agents\HealthCoach\Tools\RememberAboutUserTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoachMemoryToolsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function remember_tool_persists_a_fact_scoped_to_its_user_with_kind_derived_salience(): void
    {
        $user = User::factory()->create();
        $tool = (new RememberAboutUserTool($user))();

        $payload = json_decode($tool->handle(content: 'Allergic to penicillin', kind: 'condition'), true);

        $this->assertTrue($payload['remembered']);
        $this->assertSame('condition', $payload['kind']);
        $this->assertDatabaseHas('coach_memories', [
            'user_id' => $user->id,
            'content' => 'Allergic to penicillin',
            'kind' => 'condition',
            'salience' => 5,
        ]);
    }

    #[Test]
    public function remember_tool_falls_back_to_fact_for_an_unknown_kind(): void
    {
        $user = User::factory()->create();
        $tool = (new RememberAboutUserTool($user))();

        $payload = json_decode($tool->handle(content: 'Likes oat milk', kind: 'beverage'), true);

        $this->assertSame('fact', $payload['kind']);
    }

    #[Test]
    public function forget_tool_soft_forgets_a_previously_remembered_fact(): void
    {
        $user = User::factory()->create();
        (new RememberAboutUserTool($user))()->handle(content: 'Wants to run a 10k', kind: 'goal');

        $payload = json_decode((new ForgetAboutUserTool($user))()->handle(content: 'Wants to run a 10k'), true);

        $this->assertTrue($payload['forgotten']);
        $this->assertDatabaseHas('coach_memories', ['user_id' => $user->id, 'is_active' => false]);
    }
}
