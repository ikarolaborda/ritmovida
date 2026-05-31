<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Exercise;
use App\Models\Food;
use Database\Seeders\ExerciseSeeder;
use Database\Seeders\FoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Guards the prod reference-catalog backfill (migration seed_reference_catalogs):
 * the seeders must produce a non-empty catalog and stay idempotent, since the
 * migration runs them on every deploy.
 */
final class ReferenceCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_a_non_empty_exercise_catalog_idempotently(): void
    {
        $this->assertSame(0, Exercise::query()->count());

        (new ExerciseSeeder)->run();
        $firstCount = Exercise::query()->count();

        $this->assertGreaterThan(0, $firstCount);
        $this->assertNotNull(Exercise::query()->where('name', 'Walking (3 mph)')->first());

        (new ExerciseSeeder)->run();

        $this->assertSame($firstCount, Exercise::query()->count());
    }

    #[Test]
    public function it_seeds_a_non_empty_food_catalog_idempotently(): void
    {
        $this->assertSame(0, Food::query()->count());

        (new FoodSeeder)->run();
        $firstCount = Food::query()->count();

        $this->assertGreaterThan(0, $firstCount);

        (new FoodSeeder)->run();

        $this->assertSame($firstCount, Food::query()->count());
    }

    #[Test]
    public function the_backfill_migration_does_not_seed_under_tests(): void
    {
        /*
         * RefreshDatabase already ran every migration, including the backfill. Its
         * runningUnitTests() guard must keep the catalog empty so count-based tests
         * (e.g. ExerciseControllerTest) stay deterministic.
         */
        $this->assertSame(0, Exercise::query()->count());
        $this->assertSame(0, Food::query()->count());
    }
}
