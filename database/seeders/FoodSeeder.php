<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Food;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class FoodSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Bootstrap a small but useful catalog so the meal logger has something
     * to autocomplete against on a fresh install.
     */
    public function run(): void
    {
        $catalog = [
            ['name' => 'Chicken breast (raw)', 'kcal' => 165, 'protein' => 31, 'carbs' => 0,  'fat' => 3.6, 'fiber' => 0],
            ['name' => 'Beef steak (raw)',     'kcal' => 250, 'protein' => 26, 'carbs' => 0,  'fat' => 17,  'fiber' => 0],
            ['name' => 'Salmon (raw)',         'kcal' => 208, 'protein' => 20, 'carbs' => 0,  'fat' => 13,  'fiber' => 0],
            ['name' => 'Whole egg',            'kcal' => 155, 'protein' => 13, 'carbs' => 1.1, 'fat' => 11,  'fiber' => 0],
            ['name' => 'Whole milk',           'kcal' => 61,  'protein' => 3.2, 'carbs' => 4.8, 'fat' => 3.3, 'fiber' => 0],
            ['name' => 'Greek yogurt (plain)', 'kcal' => 59,  'protein' => 10, 'carbs' => 3.6, 'fat' => 0.4, 'fiber' => 0],
            ['name' => 'White rice (cooked)',  'kcal' => 130, 'protein' => 2.7, 'carbs' => 28, 'fat' => 0.3, 'fiber' => 0.4],
            ['name' => 'Brown rice (cooked)',  'kcal' => 111, 'protein' => 2.6, 'carbs' => 23, 'fat' => 0.9, 'fiber' => 1.8],
            ['name' => 'Whole wheat bread',    'kcal' => 247, 'protein' => 13, 'carbs' => 41, 'fat' => 4.2, 'fiber' => 7],
            ['name' => 'Oats (raw)',           'kcal' => 389, 'protein' => 17, 'carbs' => 66, 'fat' => 7,   'fiber' => 10.6],
            ['name' => 'Banana',               'kcal' => 89,  'protein' => 1.1, 'carbs' => 23, 'fat' => 0.3, 'fiber' => 2.6],
            ['name' => 'Apple',                'kcal' => 52,  'protein' => 0.3, 'carbs' => 14, 'fat' => 0.2, 'fiber' => 2.4],
            ['name' => 'Broccoli (raw)',       'kcal' => 34,  'protein' => 2.8, 'carbs' => 7,  'fat' => 0.4, 'fiber' => 2.6],
            ['name' => 'Spinach (raw)',        'kcal' => 23,  'protein' => 2.9, 'carbs' => 3.6, 'fat' => 0.4, 'fiber' => 2.2],
            ['name' => 'Almonds',              'kcal' => 579, 'protein' => 21, 'carbs' => 22, 'fat' => 50,  'fiber' => 12.5],
            ['name' => 'Olive oil',            'kcal' => 884, 'protein' => 0,  'carbs' => 0,  'fat' => 100, 'fiber' => 0],
            ['name' => 'Pasta (cooked)',       'kcal' => 131, 'protein' => 5,  'carbs' => 25, 'fat' => 1.1, 'fiber' => 1.8],
            ['name' => 'Potato (boiled)',      'kcal' => 87,  'protein' => 1.9, 'carbs' => 20, 'fat' => 0.1, 'fiber' => 1.8],
            ['name' => 'Black beans (cooked)', 'kcal' => 132, 'protein' => 8.9, 'carbs' => 24, 'fat' => 0.5, 'fiber' => 8.7],
            ['name' => 'Tofu (firm)',          'kcal' => 144, 'protein' => 17, 'carbs' => 3,  'fat' => 8.7, 'fiber' => 2.3],
        ];

        foreach ($catalog as $item) {
            Food::query()->updateOrCreate(
                ['name' => $item['name'], 'brand' => null],
                [
                    'kcal_per_100g' => $item['kcal'],
                    'protein_g_per_100g' => $item['protein'],
                    'carbs_g_per_100g' => $item['carbs'],
                    'fat_g_per_100g' => $item['fat'],
                    'fiber_g_per_100g' => $item['fiber'],
                ],
            );
        }
    }
}
