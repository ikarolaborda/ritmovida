<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\Profile;
use App\Models\TherapySlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FormValidationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_booking_requires_consent_in_the_members_language(): void
    {
        $slot = TherapySlot::factory()->create();
        $messages = [
            'en' => 'To book, consent to sharing your name and session time.',
            'pt_BR' => 'Para agendar, autorize o compartilhamento do seu nome e do horário da sessão.',
            'nl_BE' => 'Geef toestemming om je naam en het tijdstip van de afspraak te delen voordat je boekt.',
        ];

        foreach ($messages as $locale => $message) {
            app()->setLocale($locale);
            $user = User::factory()->create(['locale' => $locale]);
            Profile::factory()->for($user)->create(['dob' => now()->subYears(30)->toDateString()]);

            Volt::actingAs($user)
                ->test('pages.therapy.index')
                ->set('selectedSlotId', $slot->id)
                ->call('book')
                ->assertHasErrors('consentAccepted')
                ->assertSee($message);
        }

        $this->assertDatabaseCount('therapy_bookings', 0);
    }

    #[Test]
    public function tracking_errors_translate_nested_fields_and_numeric_limits(): void
    {
        $messages = [
            'pt_BR' => [
                'O campo peso em gramas não deve ser maior que 5000.',
                'O campo duração em minutos deve ser pelo menos 0.',
                'A data de início não pode ser futura.',
            ],
            'nl_BE' => [
                'De waarde voor gewicht in gram mag maximaal 5000 zijn.',
                'De waarde voor duur in minuten moet minstens 0 zijn.',
                'De startdatum mag niet in de toekomst liggen.',
            ],
        ];

        foreach ($messages as $locale => [$food, $workout, $medication]) {
            app()->setLocale($locale);

            $errors = Validator::make([
                'items' => [['grams' => 5001]],
                'rows' => [['minutes' => -1]],
                'started_on' => now()->addDay()->toDateString(),
            ], [
                'items.*.grams' => ['numeric', 'max:5000'],
                'rows.*.minutes' => ['numeric', 'min:0'],
                'started_on' => ['date', 'before_or_equal:today'],
            ])->errors();

            $this->assertSame($food, $errors->first('items.0.grams'));
            $this->assertSame($workout, $errors->first('rows.0.minutes'));
            $this->assertSame($medication, $errors->first('started_on'));
        }
    }

    #[Test]
    public function dutch_and_portuguese_signup_errors_do_not_fall_back_to_english(): void
    {
        foreach (['pt_BR' => 'As senhas não coincidem.', 'nl_BE' => 'De wachtwoorden komen niet overeen.'] as $locale => $message) {
            app()->setLocale($locale);

            Volt::test('auth.register')
                ->set('name', 'Test Member')
                ->set('email', 'signup@example.test')
                ->set('password', 'test-password')
                ->set('password_confirmation', 'incorrect')
                ->call('register')
                ->assertHasErrors('password')
                ->assertSee($message);
        }

        $this->assertDatabaseCount('users', 0);
    }
}
