<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Coach;

use App\Models\AiUsage;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class StreamCoachReplyControllerTest extends TestCase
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
    public function it_streams_and_persists_the_assistant_reply(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);

        Prism::fake([TextResponseFake::make()->withText('Drink some water and walk today.')]);

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/event-stream; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('data:', $content);
        $this->assertStringContainsString('"delta"', $content);
        $this->assertStringContainsString('event: done', $content);

        // The fake splits the text across delta frames; the persisted message
        // holds the full reconstructed reply.
        $assistant = CoachMessage::query()
            ->where('coach_conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant);
        $this->assertStringContainsString('water', $assistant->content);

        // Persistence is the agent's responsibility alone; the controller must
        // not independently save a second assistant turn.
        $this->assertSame(1, CoachMessage::query()
            ->where('coach_conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->count());
    }

    #[Test]
    public function it_persists_nothing_and_emits_an_error_frame_when_generation_fails(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);

        // Force a throw inside the generation path (stand-in for any
        // transport/runtime failure, e.g. a mid-stream timeout).
        File::partialMock()
            ->shouldReceive('get')
            ->with(resource_path('agents/health-coach.system.md'))
            ->andThrow(new \RuntimeException('Unable to read from stream'));

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));

        $response->assertOk();
        $this->assertStringContainsString('event: error', $response->streamedContent());

        // Nothing is persisted: no error bubble (which used to leak raw exception
        // text and block regeneration), and the unanswered user message stays
        // last so a retry can re-run the turn. The failed call is never metered.
        $this->assertSame(0, CoachMessage::query()->where('role', 'assistant')->count());
        $this->assertSame(0, AiUsage::query()->count());
    }

    #[Test]
    public function it_does_not_regenerate_when_the_last_message_is_an_assistant_reply(): void
    {
        $user = User::factory()->create();
        $conversation = CoachConversation::query()->create(['user_id' => $user->id, 'title' => 'Test']);
        CoachMessage::query()->create(['coach_conversation_id' => $conversation->id, 'role' => 'user', 'content' => 'hi']);
        CoachMessage::query()->create(['coach_conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'hello']);

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));

        $response->assertOk();
        $this->assertStringContainsString('event: done', $response->streamedContent());
        $this->assertSame(1, CoachMessage::query()->where('role', 'assistant')->count());
    }

    #[Test]
    public function it_does_not_generate_when_a_stream_is_already_in_flight(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationWithPendingUserMessage($user);

        // Simulate a concurrent stream already holding the per-conversation lock.
        Cache::lock('coach-stream:'.$conversation->id, 130)->get();

        $response = $this->actingAs($user)->post(route('coach.reply_stream', $conversation));

        $response->assertOk();
        $this->assertStringContainsString('event: done', $response->streamedContent());
        $this->assertSame(0, CoachMessage::query()->where('role', 'assistant')->count());
    }

    #[Test]
    public function it_forbids_streaming_another_users_conversation(): void
    {
        $conversation = $this->conversationWithPendingUserMessage(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->post(route('coach.reply_stream', $conversation))
            ->assertForbidden();
    }
}
