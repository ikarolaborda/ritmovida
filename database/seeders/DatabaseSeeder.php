<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            FoodSeeder::class,
            ExerciseSeeder::class,
        ]);

        if (app()->environment('local', 'testing')) {
            User::query()->firstOrCreate(
                ['email' => 'test@heartbeat.local'],
                ['name' => 'Test User', 'password' => Hash::make('password')],
            );
        }
    }
}
