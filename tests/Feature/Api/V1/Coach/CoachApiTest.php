<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Coach;

use App\Models\AiRecommendation;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class CoachApiTest extends TestCase
{
    use RefreshDatabase;

    private function conversationWithPendingUserMessage(User $user): CoachConversation
    {
        $conversation = CoachConversation::query()->create(['user_id' => $user->id, 'title' => 'Test']);
        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'How am I doing this week?',
        ]);

        return $conversation;
    }

    #[Test]
    public function the_coach_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/coach/conversations')->assertUnauthorized();
        $this->postJson('/api/v1/coach/messages', [])->assertUnauthorized();
        $this->getJson('/api/v1/coach/recommendations')->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_users_conversations_with_messages(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $conversation = $this->conversationWithPendingUserMessage($user);

        $this->getJson('/api/v1/coach/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $conversation->id)
            ->assertJsonPath('data.0.messages.0.role', 'user')
            ->assertJsonPath('data.0.messages.0.content', 'How am I doing this week?');
    }

    #[Test]
    public function it_does_not_list_another_users_conversations(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->conversationWithPendingUserMessage(User::factory()->create());

        $this->getJson('/api/v1/coach/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_creates_a_new_conversation_when_none_is_given(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/coach/messages', [
            'content' => 'Should I run today?',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.message.role', 'user')
            ->assertJsonPath('data.message.content', 'Should I run today?')
            ->assertJsonPath('data.conversation.title', 'Should I run today?');

        $conversationId = $response->json('data.conversation.id');

        $this->assertDatabaseHas('coach_conversations', ['id' => $conversationId, 'user_id' => $user->id]);
        $this->assertDatabaseHas('coach_messages', [
            'coach_conversation_id' => $conversationId,
            'role' => 'user',
            'content' => 'Should I run today?',
        ]);
    }

    #[Test]
    public function it_appends_a_message_to_an_existing_conversation(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $conversation = CoachConversation::query()->create(['user_id' => $user->id, 'title' => 'Existing']);

        $this->postJson('/api/v1/coach/messages', [
            'content' => 'And tomorrow?',
            'conversation_id' => $conversation->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.conversation.id', $conversation->id)
            ->assertJsonPath('data.conversation.title', 'Existing');

        $this->assertSame(1, CoachMessage::query()->where('coach_conversation_id', $conversation->id)->count());
    }

    #[Test]
    public function it_rejects_posting_to_another_users_conversation(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $foreign = CoachConversation::query()->create(['user_id' => User::factory()->create()->id, 'title' => 'Theirs']);

        $this->postJson('/api/v1/coach/messages', [
            'content' => 'Sneaky',
            'conversation_id' => $foreign->id,
        ])->assertJsonValidationErrorFor('conversation_id');

        $this->assertSame(0, CoachMessage::query()->where('coach_conversation_id', $foreign->id)->count());
    }

    #[Test]
    public function it_validates_the_message_content(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/coach/messages', [])
            ->assertJsonValidationErrorFor('content');
    }

    #[Test]
    public function it_streams_the_assistant_reply_over_the_token_authed_route(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $conversation = $this->conversationWithPendingUserMessage($user);

        Prism::fake([TextResponseFake::make()->withText('Drink some water and walk today.')]);

        $response = $this->get('/api/v1/coach/conversations/'.$conversation->id.'/stream');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/event-stream; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('data:', $content);
        $this->assertStringContainsString('"delta"', $content);
        $this->assertStringContainsString('event: done', $content);

        $assistant = CoachMessage::query()
            ->where('coach_conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant);
        $this->assertStringContainsString('water', $assistant->content);
    }

    #[Test]
    public function it_forbids_streaming_another_users_conversation(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $foreign = $this->conversationWithPendingUserMessage(User::factory()->create());

        $this->get('/api/v1/coach/conversations/'.$foreign->id.'/stream')
            ->assertForbidden();
    }

    #[Test]
    public function it_returns_404_for_a_missing_conversation_stream(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->get('/api/v1/coach/conversations/999999/stream')
            ->assertNotFound();
    }

    #[Test]
    public function it_does_not_500_when_coach_generation_fails(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $conversation = $this->conversationWithPendingUserMessage($user);

        // No fake response queued: the agent's generation throws, modelling a
        // missing provider key. The stream must still complete (200) and record
        // a defined assistant turn rather than 500-ing.
        Prism::fake([]);

        $response = $this->get('/api/v1/coach/conversations/'.$conversation->id.'/stream');

        $response->assertOk();
        $response->streamedContent();

        $this->assertSame(
            1,
            CoachMessage::query()
                ->where('coach_conversation_id', $conversation->id)
                ->where('role', 'assistant')
                ->count(),
        );
    }

    #[Test]
    public function it_lists_the_users_recommendations(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $recommendation = AiRecommendation::factory()->for($user)->create(['title' => 'Weekly check-in']);

        $this->getJson('/api/v1/coach/recommendations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $recommendation->id)
            ->assertJsonPath('data.0.title', 'Weekly check-in');
    }

    #[Test]
    public function it_does_not_list_another_users_recommendations(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        AiRecommendation::factory()->for(User::factory()->create())->create();

        $this->getJson('/api/v1/coach/recommendations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
