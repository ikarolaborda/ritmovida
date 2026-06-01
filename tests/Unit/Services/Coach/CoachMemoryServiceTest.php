<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Coach;

use App\Enums\CoachMemoryKindEnum;
use App\Models\CoachMemory;
use App\Models\User;
use App\Services\Coach\CoachMemoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoachMemoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private CoachMemoryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CoachMemoryService;
    }

    #[Test]
    public function it_remembers_a_durable_fact(): void
    {
        $user = User::factory()->create();

        $memory = $this->service->remember($user, 'Prefers vegetarian meals', CoachMemoryKindEnum::Preference);

        $this->assertDatabaseHas('coach_memories', [
            'user_id' => $user->id,
            'content' => 'Prefers vegetarian meals',
            'kind' => 'preference',
            'is_active' => true,
        ]);
        $this->assertSame($user->id, $memory->user_id);
    }

    #[Test]
    public function it_deduplicates_the_same_fact_and_bumps_salience_to_a_capped_max(): void
    {
        $user = User::factory()->create();

        $this->service->remember($user, '  Allergic   to penicillin ', CoachMemoryKindEnum::Condition, 2);
        // Same fact (normalised), higher salience, and an over-the-ceiling value.
        $this->service->remember($user, 'Allergic to penicillin', CoachMemoryKindEnum::Condition, 9);

        $this->assertSame(1, CoachMemory::query()->where('user_id', $user->id)->count());
        $this->assertSame(5, (int) CoachMemory::query()->where('user_id', $user->id)->first()->salience);
    }

    #[Test]
    public function it_recalls_protected_kinds_first_even_below_more_salient_facts(): void
    {
        $user = User::factory()->create();
        CoachMemory::factory()->for($user)->kind(CoachMemoryKindEnum::Condition)->create(['salience' => 1, 'content' => 'Has asthma']);
        CoachMemory::factory()->count(25)->for($user)->kind(CoachMemoryKindEnum::Fact)->create(['salience' => 5]);

        $recalled = $this->service->recallFor($user, 20);

        $this->assertCount(20, $recalled);
        $this->assertTrue(
            $recalled->contains(fn (CoachMemory $m): bool => $m->content === 'Has asthma'),
            'A protected (condition) memory must always be recalled, even when many higher-salience facts exist.',
        );
    }

    #[Test]
    public function it_only_recalls_active_memories(): void
    {
        $user = User::factory()->create();
        CoachMemory::factory()->for($user)->create(['content' => 'active one']);
        CoachMemory::factory()->for($user)->inactive()->create(['content' => 'forgotten one']);

        $recalled = $this->service->recallFor($user);

        $this->assertCount(1, $recalled);
        $this->assertSame('active one', $recalled->first()->content);
    }

    #[Test]
    public function it_soft_forgets_by_content_so_recall_excludes_it(): void
    {
        $user = User::factory()->create();
        $this->service->remember($user, 'Wants to run a 10k', CoachMemoryKindEnum::Goal);

        $this->assertTrue($this->service->forgetByContent($user, 'Wants to run a 10k'));

        $this->assertCount(0, $this->service->recallFor($user));
        // Soft: the row survives for audit.
        $this->assertDatabaseHas('coach_memories', ['user_id' => $user->id, 'is_active' => false]);
    }

    #[Test]
    public function it_prunes_low_value_facts_beyond_the_cap_but_never_protected_kinds(): void
    {
        $user = User::factory()->create();
        CoachMemory::factory()->for($user)->kind(CoachMemoryKindEnum::Condition)->create(['salience' => 1, 'content' => 'protected']);
        CoachMemory::factory()->count(4)->for($user)->kind(CoachMemoryKindEnum::Fact)->create(['salience' => 2]);

        $this->service->pruneToCap($user, 2);

        $this->assertDatabaseHas('coach_memories', ['user_id' => $user->id, 'content' => 'protected']);
        $this->assertSame(2, CoachMemory::query()->where('user_id', $user->id)->active()->count());
    }

    #[Test]
    public function recall_stays_bounded_by_the_limit_even_when_protected_memories_overflow(): void
    {
        $user = User::factory()->create();
        CoachMemory::factory()->count(25)->for($user)->kind(CoachMemoryKindEnum::Condition)->create();

        // Protected kinds are prioritised but still capped — prompt size can't grow without bound.
        $this->assertCount(20, $this->service->recallFor($user, 20));
    }

    #[Test]
    public function it_isolates_memory_per_user_with_no_collisions(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->service->remember($alice, 'Allergic to penicillin', CoachMemoryKindEnum::Condition);

        // Bob shares the identical fact text — must be a separate row, never a collision.
        $this->service->remember($bob, 'Allergic to penicillin', CoachMemoryKindEnum::Condition);

        $this->assertCount(1, $this->service->recallFor($alice));
        $this->assertCount(1, $this->service->recallFor($bob));
        $this->assertSame(2, CoachMemory::query()->count());

        // Bob cannot forget Alice's memory.
        $this->assertFalse($this->service->forgetByContent($bob, 'something only alice said'));
    }
}
