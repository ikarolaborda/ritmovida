<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Enums\GoalTypeEnum;
use App\Models\BodyComposition;
use App\Models\Goal;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MetricDisplayTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function languages(): array
    {
        return [
            'English' => ['en', '72.35', '18.5', '68.5'],
            'Brazilian Portuguese' => ['pt_BR', '72,35', '18,5', '68,5'],
            'Belgian Dutch' => ['nl_BE', '72,35', '18,5', '68,5'],
        ];
    }

    #[Test]
    #[DataProvider('languages')]
    public function readings_and_goals_use_the_members_number_format(string $locale, string $weight, string $fat, string $target): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['locale' => $locale]);
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 72_350, 'measured_at' => now()]);
        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmi' => 23.1,
            'body_fat_pct' => 18.5,
        ]);
        Goal::factory()->for($user)->create(['type' => GoalTypeEnum::Weight, 'target_value' => 68.5]);

        $this->actingAs($user);
        foreach (['dashboard', 'measurements.index', 'measurements.show', 'history.index'] as $route) {
            $this->get(route($route, $route === 'measurements.show' ? [$reading] : []))
                ->assertOk()
                ->assertSeeText($weight.' kg')
                ->assertSeeText($fat);
        }
        $this->get(route('goals.index'))->assertOk()->assertSeeText($weight)->assertSeeText($target.' kg');
    }
}
