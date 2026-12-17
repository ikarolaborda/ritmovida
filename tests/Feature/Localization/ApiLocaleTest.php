<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Enums\GoalTypeEnum;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class ApiLocaleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function validation_error_summaries_use_the_same_language_as_the_individual_fields(): void
    {
        foreach ([
            'pt-BR' => ['(e mais 1 erro)', '(e mais 2 erros)'],
            'nl-BE' => ['(en nog 1 fout)', '(en nog 2 fouten)'],
            'en' => ['(and 1 more error)', '(and 2 more errors)'],
        ] as $language => [$singular, $plural]) {
            $headers = ['Accept-Language' => $language];
            $this->postJson(route('api.v1.auth.login'), [], $headers)
                ->assertUnprocessable()
                ->assertJsonPath('message', fn (string $message): bool => str_ends_with($message, $singular));
            $this->postJson(route('api.v1.auth.register'), [], $headers)
                ->assertUnprocessable()
                ->assertJsonPath('message', fn (string $message): bool => str_ends_with($message, $plural));
        }
    }

    #[Test]
    public function guests_receive_localized_login_errors_without_a_session_or_a_persistent_locale_change(): void
    {
        app()->setLocale('en');

        $this->postJson(route('api.v1.auth.login'), ['email' => 'invalid'], ['Accept-Language' => 'nl-BE'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Vul een geldig e-mailadres in.');

        $this->postJson(route('api.v1.auth.login'), [
            'email' => 'unknown@example.test',
            'password' => 'incorrect',
        ], ['Accept-Language' => 'pt-BR'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Essas credenciais não correspondem aos nossos registros.');

        $this->postJson(route('api.v1.auth.login'), ['email' => 'invalid'], ['Accept-Language' => 'fr-FR'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The email field must be a valid email address.');

        $this->assertSame('en', app()->getLocale());
    }

    /**
     * @return array<string, array{?string, ?string, string}>
     */
    public static function goalLanguages(): array
    {
        return [
            'Dutch header over profile' => ['nl-BE', 'pt_BR', 'Gewicht'],
            'Portuguese header over profile' => ['pt-BR', 'en', 'Peso'],
            'English header over profile' => ['en', 'nl_BE', 'Weight'],
            'language weights' => ['fr-FR, en;q=0.2, nl-BE;q=0.8', 'pt_BR', 'Gewicht'],
            'unsupported header uses profile' => ['fr-FR', 'pt_BR', 'Peso'],
            'excluded header uses profile' => ['en;q=0', 'nl_BE', 'Gewicht'],
            'absent header uses profile' => [null, 'nl_BE', 'Gewicht'],
            'absent profile uses default' => [null, null, 'Weight'],
            'unsupported profile uses default' => ['fr', 'zz', 'Weight'],
        ];
    }

    #[Test]
    #[DataProvider('goalLanguages')]
    public function progress_labels_respect_the_request_then_profile_then_default(
        ?string $header,
        ?string $profile,
        string $label,
    ): void {
        app()->setLocale('en');
        $user = User::factory()->create(['locale' => $profile]);
        Goal::factory()->for($user)->create(['type' => GoalTypeEnum::Weight]);
        Sanctum::actingAs($user);

        // Symfony's test request factory otherwise supplies en-US for an omitted header.
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => $header])
            ->getJson(route('api.v1.goals.index'))
            ->assertOk()
            ->assertJsonPath('data.0.progress.label', $label)
            ->assertJsonPath('data.0.type', 'weight');

        $this->assertSame($profile, $user->fresh()->locale);
        $this->assertSame('en', app()->getLocale());
    }

    #[Test]
    public function a_signed_in_mobile_request_localizes_form_validation_without_writing_a_preference(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        Sanctum::actingAs($user);

        $this->postJson(route('api.v1.goals.store'), [], ['Accept-Language' => 'pt-BR'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'O campo tipo é obrigatório.');

        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function the_stream_uses_the_api_language_while_web_keeps_the_saved_profile_language(): void
    {
        $user = User::factory()->create(['locale' => 'pt_BR']);
        $mobile = $this->pendingConversation($user);
        $web = $this->pendingConversation($user);
        $prism = Prism::fake([
            TextResponseFake::make()->withText('Antwoord'),
            TextResponseFake::make()->withText('Resposta'),
        ]);

        Sanctum::actingAs($user);
        $headers = ['Accept-Language' => 'nl-BE'];
        $this->get(route('api.v1.coach.conversations.stream', $mobile), $headers)
            ->assertOk()
            ->streamedContent();

        $this->actingAs($user, 'web')
            ->post(route('coach.reply_stream', $web), [], $headers)
            ->assertOk()
            ->streamedContent();

        $prism->assertRequest(function (array $requests): void {
            $this->assertCount(2, $requests);
            $this->assertStringContainsString('Always reply in Belgian Dutch', $requests[0]->systemPrompts()[0]->content);
            $this->assertStringContainsString('Always reply in Brazilian Portuguese', $requests[1]->systemPrompts()[0]->content);
        });
        $this->assertSame('pt_BR', $user->fresh()->locale);
    }

    #[Test]
    public function delayed_stream_errors_keep_the_negotiated_api_language(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create(['locale' => 'pt_BR']);
        $conversation = $this->pendingConversation($user);
        Sanctum::actingAs($user);
        File::partialMock()
            ->shouldReceive('get')
            ->with(resource_path('agents/health-coach.system.md'))
            ->andThrow(new \RuntimeException('Unable to read from stream'));

        $response = $this->get(route('api.v1.coach.conversations.stream', $conversation), ['Accept-Language' => 'nl-BE'])
            ->assertOk();

        $this->assertSame('en', app()->getLocale());
        $this->assertStringContainsString('Ik kon de coachdienst niet bereiken.', $response->streamedContent());
        $this->assertSame('pt_BR', $user->fresh()->locale);
    }

    private function pendingConversation(User $user): CoachConversation
    {
        $conversation = CoachConversation::query()->create(['user_id' => $user->id, 'title' => 'Test']);
        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'What trends stand out in my measurements?',
        ]);

        return $conversation;
    }
}
