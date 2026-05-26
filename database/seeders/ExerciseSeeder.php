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
     * Seed a broad catalog of common gym exercises with MET values (drawn from
     * the Compendium of Physical Activities) so users can pick from a known
     * list and the kcal estimator has reasonable defaults per exercise.
     */
    public function run(): void
    {
        $catalog = [
            // Cardio
            ['Walking (3 mph)',                 'cardio',   3.5],
            ['Walking (brisk, 4 mph)',          'cardio',   5.0],
            ['Running (6 mph)',                 'cardio',   9.8],
            ['Running (8 mph)',                 'cardio',  11.8],
            ['Running (10 mph)',                'cardio',  14.5],
            ['Cycling (12-14 mph)',             'cardio',   8.0],
            ['Cycling (16-19 mph)',             'cardio',  12.0],
            ['Cycling (stationary, moderate)',  'cardio',   7.0],
            ['Elliptical',                      'cardio',   5.0],
            ['Stair climber',                   'cardio',   9.0],
            ['Rowing (moderate)',               'cardio',   7.0],
            ['Rowing (vigorous)',               'cardio',   8.5],
            ['Swimming (moderate)',             'cardio',   6.0],
            ['Swimming (vigorous)',             'cardio',   9.8],
            ['Jump rope',                       'cardio',  12.3],
            ['HIIT',                            'cardio',   8.0],
            ['Burpees',                         'cardio',   8.0],
            ['Mountain climbers',               'cardio',   8.0],
            ['Battle ropes',                    'cardio',   8.0],
            ['Box jumps',                       'cardio',   8.0],

            // Strength — barbell / compound
            ['Bench press',                     'strength', 5.0],
            ['Incline bench press',             'strength', 5.0],
            ['Back squat',                      'strength', 6.0],
            ['Front squat',                     'strength', 6.0],
            ['Deadlift',                        'strength', 6.0],
            ['Romanian deadlift',               'strength', 6.0],
            ['Overhead press',                  'strength', 5.0],
            ['Barbell row',                     'strength', 5.0],
            ['Power clean',                     'strength', 6.0],
            ['Hip thrust',                      'strength', 5.0],
            ['Leg press',                       'strength', 5.0],

            // Strength — bodyweight / accessory
            ['Pull-ups',                        'strength', 8.0],
            ['Chin-ups',                        'strength', 8.0],
            ['Push-ups',                        'strength', 8.0],
            ['Dips',                            'strength', 6.0],
            ['Lunges',                          'strength', 5.0],
            ['Bulgarian split squat',           'strength', 5.0],
            ['Plank',                           'strength', 3.3],
            ['Sit-ups',                         'strength', 4.0],
            ['Crunches',                        'strength', 3.8],
            ['Leg raises',                      'strength', 4.0],
            ['Russian twists',                  'strength', 4.0],
            ['Bicep curls',                     'strength', 3.5],
            ['Triceps extension',               'strength', 3.5],
            ['Lateral raises',                  'strength', 3.5],
            ['Lat pulldown',                    'strength', 4.0],
            ['Seated cable row',                'strength', 4.0],
            ['Leg extension',                   'strength', 4.0],
            ['Leg curl',                        'strength', 4.0],
            ['Calf raises',                     'strength', 3.5],
            ['Kettlebell swing',                'strength', 9.8],
            ['Farmer\'s carry',                 'strength', 6.0],

            // Mobility / flexibility
            ['Yoga (Hatha)',                    'mobility', 2.5],
            ['Yoga (Power)',                    'mobility', 4.0],
            ['Pilates',                         'mobility', 3.0],
            ['Stretching',                      'mobility', 2.3],
            ['Foam rolling',                    'mobility', 2.3],
            ['Mobility drills',                 'mobility', 3.0],

            // Sport
            ['Soccer (casual)',                 'sport',    7.0],
            ['Basketball',                      'sport',    6.5],
            ['Tennis (singles)',                'sport',    8.0],
            ['Boxing (sparring)',               'sport',    7.8],
            ['Climbing (rock)',                 'sport',    8.0],
            ['Hiking',                          'sport',    6.0],
            ['Dancing',                         'sport',    5.0],
            ['Badminton',                       'sport',    5.5],
            ['Volleyball',                      'sport',    4.0],
            ['Martial arts',                    'sport',   10.3],
        ];

        foreach ($catalog as [$name, $category, $met]) {
            Exercise::query()->updateOrCreate(
                ['name' => $name],
                ['category' => $category, 'met' => $met],
            );
        }
    }
}
