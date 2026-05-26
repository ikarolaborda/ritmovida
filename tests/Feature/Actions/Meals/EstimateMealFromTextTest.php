<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Meals;

use App\Actions\Meals\EstimateMealFromText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class EstimateMealFromTextTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_normalizes_estimated_items_and_drops_blank_names(): void
    {
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Scrambled eggs', 'grams' => 120, 'kcal_per_100g' => 148, 'protein_g_per_100g' => 10.5, 'carbs_g_per_100g' => 1.6, 'fat_g_per_100g' => 11, 'fiber_g_per_100g' => 0],
                    ['name' => '', 'grams' => 0, 'kcal_per_100g' => 0, 'protein_g_per_100g' => 0, 'carbs_g_per_100g' => 0, 'fat_g_per_100g' => 0, 'fiber_g_per_100g' => 0],
                ],
            ]),
        ]);

        $result = app(EstimateMealFromText::class)->execute('two scrambled eggs');

        $this->assertCount(1, $result);
        $this->assertSame('Scrambled eggs', $result[0]['name']);
        $this->assertSame(148, $result[0]['kcal_per_100g']);
        $this->assertSame(120.0, $result[0]['grams']);
    }
}
