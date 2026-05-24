<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Exercise;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ExerciseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed a baseline of common exercises with MET values so the kcal
     * estimator inside workouts has reasonable defaults.
     */
    public function run(): void
    {
        $catalog = [
            ['Walking (3 mph)',     'cardio',   3.5],
            ['Running (6 mph)',     'cardio',   9.8],
            ['Running (8 mph)',     'cardio',  11.8],
            ['Cycling (12-14 mph)', 'cardio',   8.0],
            ['Swimming (moderate)', 'cardio',   6.0],
            ['Rowing (moderate)',   'cardio',   7.0],
            ['Jump rope',           'cardio',  12.3],
            ['HIIT',                'cardio',   8.0],
            ['Yoga (Hatha)',        'mobility', 2.5],
            ['Pilates',             'mobility', 3.0],
            ['Stretching',          'mobility', 2.3],
            ['Bench press',         'strength', 5.0],
            ['Back squat',          'strength', 6.0],
            ['Deadlift',            'strength', 6.0],
            ['Overhead press',      'strength', 5.0],
            ['Pull-ups',            'strength', 8.0],
            ['Push-ups',            'strength', 8.0],
            ['Plank',               'strength', 3.3],
            ['Lunges',              'strength', 5.0],
            ['Soccer (casual)',     'sport',    7.0],
        ];

        foreach ($catalog as [$name, $category, $met]) {
            Exercise::query()->updateOrCreate(
                ['name' => $name],
                ['category' => $category, 'met' => $met],
            );
        }
    }
}
