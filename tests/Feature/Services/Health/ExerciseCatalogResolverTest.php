<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Models\Exercise;
use App\Services\Health\ExerciseCatalogResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ExerciseCatalogResolverTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): void
    {
        foreach (['Pull-ups', 'Bench press', 'Incline bench press', 'Running (6 mph)', 'Back squat'] as $name) {
            Exercise::factory()->create(['name' => $name]);
        }
    }

    #[Test]
    public function it_resolves_exact_names_ignoring_case_and_punctuation(): void
    {
        $this->seedCatalog();
        $resolver = new ExerciseCatalogResolver;

        $this->assertSame('Pull-ups', $resolver->resolve('pull ups')?->name);
        $this->assertSame('Back squat', $resolver->resolve('  BACK   SQUAT ')?->name);
    }

    #[Test]
    public function it_resolves_known_aliases(): void
    {
        $this->seedCatalog();
        $resolver = new ExerciseCatalogResolver;

        $this->assertSame('Pull-ups', $resolver->resolve('chin up')?->name);
        $this->assertSame('Running (6 mph)', $resolver->resolve('treadmill run')?->name);
        $this->assertSame('Back squat', $resolver->resolve('barbell squat')?->name);
    }

    #[Test]
    public function it_returns_null_for_ambiguous_or_unknown_names(): void
    {
        $this->seedCatalog();
        $resolver = new ExerciseCatalogResolver;

        // "press" matches both bench-press entries -> ambiguous -> null.
        $this->assertNull($resolver->resolve('press'));
        $this->assertNull($resolver->resolve('underwater basket weaving'));
        $this->assertNull($resolver->resolve('   '));
    }
}
