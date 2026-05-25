<?php

use App\Agents\HealthCoach\HealthCoachAgent;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public ?int $conversationId = null;

    public string $draft = '';

    public function mount(): void
    {
        $conversation = CoachConversation::query()
            ->where('user_id', auth()->id())
            ->latest('updated_at')
            ->first()
            ?? CoachConversation::query()->create([
                'user_id' => auth()->id(),
                'title' => __('New conversation'),
            ]);

        $this->conversationId = $conversation->id;
    }

    public function startNewConversation(): void
    {
        $this->conversationId = CoachConversation::query()->create([
            'user_id' => auth()->id(),
            'title' => __('New conversation'),
        ])->id;

        $this->draft = '';
    }

    public function send(): void
    {
        $this->validate(['draft' => ['required', 'string', 'min:1', 'max:4000']]);

        $message = trim($this->draft);
        $this->draft = '';

        $conversation = $this->conversation();
        abort_unless($conversation !== null && $conversation->user_id === auth()->id(), 403);

        $agent = new HealthCoachAgent(auth()->user());

        try {
            $buffer = '';
            $canStream = ! app()->runningUnitTests();
            foreach ($agent->stream($conversation, $message) as $delta) {
                $buffer .= $delta;
                if ($canStream) {
                    $this->stream(
                        to: 'assistant-stream',
                        content: $buffer,
                        replace: true,
                    );
                }
            }
        } catch (\Throwable $exception) {
            Log::error('coach.stream_failed', [
                'user_id' => auth()->id(),
                'conversation_id' => $conversation->id,
                'error' => $exception->getMessage(),
            ]);

            CoachMessage::query()->create([
                'coach_conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => __("I couldn't reach the coach service: :error", ['error' => $exception->getMessage()]),
            ]);
        }
    }

    #[Computed]
    public function conversation(): ?CoachConversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return CoachConversation::query()
            ->where('user_id', auth()->id())
            ->with('messages')
            ->find($this->conversationId);
    }
}; ?>

<flux:card class="flex h-[70vh] flex-col">
    <div class="flex items-center justify-between border-b border-zinc-200 pb-3 dark:border-zinc-800">
        <flux:heading size="sm">{{ __('Conversation') }}</flux:heading>
        <flux:button x-on:click="$wire.startNewConversation()" size="sm" variant="ghost" icon="plus">{{ __('New') }}</flux:button>
    </div>

    <div class="flex-1 space-y-4 overflow-y-auto py-4" id="coach-transcript">
        @forelse ($this->conversation?->messages ?? [] as $message)
            <div @class([
                'flex gap-3',
                'flex-row-reverse' => $message->role === 'user',
            ])>
                <div @class([
                    'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-medium',
                    'bg-rose-500 text-white' => $message->role === 'assistant',
                    'bg-zinc-200 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200' => $message->role === 'user',
                ])>
                    {{ $message->role === 'assistant' ? 'HC' : strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div @class([
                    'max-w-[80%] rounded-2xl px-4 py-2 text-sm leading-relaxed whitespace-pre-wrap',
                    'bg-rose-50 text-zinc-900 dark:bg-rose-500/10 dark:text-zinc-100' => $message->role === 'assistant',
                    'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100' => $message->role === 'user',
                ])>{{ $message->content }}</div>
            </div>
        @empty
            <flux:text class="text-center text-sm text-zinc-500">
                {{ __('Ask the coach about your trends, today\'s plate, or what to focus on next week.') }}
            </flux:text>
        @endforelse

        <div wire:stream="assistant-stream" class="text-sm whitespace-pre-wrap"></div>
    </div>

    <form wire:submit="send" class="border-t border-zinc-200 pt-3 dark:border-zinc-800">
        <div class="flex items-end gap-2">
            <flux:textarea
                wire:model="draft"
                :placeholder="__('Ask anything…')"
                rows="2"
                class="flex-1"
                x-on:keydown.enter.prevent="if (! $event.shiftKey) $wire.send()"
            />
            <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled">
                {{ __('Send') }}
            </flux:button>
        </div>
        @error('draft')
            <flux:text class="mt-1 text-xs text-rose-500">{{ $message }}</flux:text>
        @enderror
    </form>
</flux:card>
