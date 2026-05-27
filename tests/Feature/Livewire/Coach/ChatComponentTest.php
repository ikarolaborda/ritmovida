<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Coach;

use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class ChatComponentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function mount_creates_a_conversation_if_none_exists(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('coach.chat')->assertSuccessful();

        $this->assertDatabaseCount('coach_conversations', 1);
        $this->assertDatabaseHas('coach_conversations', ['user_id' => $user->id]);
    }

    #[Test]
    public function start_new_conversation_creates_an_additional_conversation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('coach.chat')
            ->call('startNewConversation')
            ->call('startNewConversation');

        $this->assertGreaterThanOrEqual(2, CoachConversation::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function sending_a_message_streams_the_faked_reply_and_persists_messages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $fake = Prism::fake([
            TextResponseFake::make()->withText('Drink some water and aim for a 7,000-step walk today.'),
        ]);

        Volt::test('coach.chat')
            ->set('draft', 'How am I doing this week?')
            ->call('send')
            ->assertSet('draft', '')
            ->assertSet('pendingMessage', 'How am I doing this week?')
            ->call('streamReply')
            ->assertSet('pendingMessage', null);

        $conversation = CoachConversation::query()
            ->where('user_id', $user->id)
            ->with('messages')
            ->latest('updated_at')
            ->first();

        $this->assertNotNull($conversation);
        $this->assertGreaterThanOrEqual(2, $conversation->messages->count(), 'expected at least user + assistant; got: '.$conversation->messages->pluck('content')->implode(' | '));
        $this->assertSame('user', $conversation->messages[0]->role);
        $this->assertSame('How am I doing this week?', $conversation->messages[0]->content);
        $this->assertSame('assistant', $conversation->messages[1]->role);
        $this->assertStringContainsString('water', $conversation->messages[1]->content);

        $fake->assertCallCount(1);
    }

    #[Test]
    public function it_rejects_empty_messages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Prism::fake([TextResponseFake::make()->withText('hi')]);

        Volt::test('coach.chat')
            ->set('draft', '')
            ->call('send')
            ->assertHasErrors(['draft']);
    }

    #[Test]
    public function it_does_not_enqueue_a_second_reply_while_one_is_pending(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Prism::fake([TextResponseFake::make()->withText('hi')]);

        Volt::test('coach.chat')
            ->set('draft', 'first')
            ->call('send')
            ->assertSet('pendingMessage', 'first')
            ->set('draft', 'second')
            ->call('send')
            ->assertSet('pendingMessage', 'first');

        $this->assertSame(1, CoachMessage::query()->where('role', 'user')->count());
    }
}
