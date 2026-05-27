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

    public ?string $pendingMessage = null;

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
        $this->pendingMessage = null;
        unset($this->conversation);
    }

    /**
     * Fast first step: persist the user message and clear the input so the UI
     * updates instantly, then hand off to streamReply() for the slow generation.
     */
    public function send(): void
    {
        $this->validate(['draft' => ['required', 'string', 'min:1', 'max:4000']]);

        // A reply is already being generated — don't enqueue an overlapping
        // one (guards against Enter + form-submit double fire).
        if ($this->pendingMessage !== null) {
            return;
        }

        $conversation = $this->conversation();
        abort_unless($conversation !== null && $conversation->user_id === auth()->id(), 403);

        $message = trim($this->draft);

        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $message,
        ]);
        $conversation->touch();

        $this->pendingMessage = $message;
        $this->draft = '';
        unset($this->conversation);

        $this->js('$wire.streamReply()');
    }

    /**
     * Slow second step: generate the assistant reply for the pending message.
     *
     * We deliberately do NOT use Livewire's `$this->stream()` here. Mid-request
     * output flushing conflicts with nginx + php-fpm finalizing the response
     * ("Cannot modify header information — headers already sent"), which
     * truncated the JSON payload and made the chat erratic. Instead the agent
     * generates fully and persists the assistant message, which renders on the
     * normal response; a "Coach is typing…" indicator covers the wait.
     */
    public function streamReply(): void
    {
        if ($this->pendingMessage === null) {
            return;
        }

        $this->pendingMessage = null;

        $conversation = $this->conversation();
        abort_unless($conversation !== null && $conversation->user_id === auth()->id(), 403);

        $agent = new HealthCoachAgent(auth()->user());

        try {
            // Drive the generator to completion; the agent persists the
            // assistant message once generation finishes.
            foreach ($agent->streamReply($conversation) as $ignoredDelta) {
                // no-op: streaming to the browser is intentionally disabled.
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

        unset($this->conversation);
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

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Health Coach') }}</flux:heading>
        <flux:text>{{ __('Ask anything about your trends, diet, or training.') }}</flux:text>
    </header>

    <flux:card class="flex h-[70vh] flex-col">
    <div class="flex items-center justify-between border-b border-zinc-200 pb-3 dark:border-zinc-800">
        <flux:heading size="sm">{{ __('Conversation') }}</flux:heading>
        <flux:button x-on:click="$wire.startNewConversation()" size="sm" variant="ghost" icon="plus">{{ __('New') }}</flux:button>
    </div>

    <div class="flex-1 space-y-4 overflow-y-auto py-4" id="coach-transcript"
         x-data
         x-init="
            const toBottom = () => { $el.scrollTop = $el.scrollHeight };
            new MutationObserver(toBottom).observe($el, { childList: true, subtree: true, characterData: true });
            $nextTick(toBottom);
         ">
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

        <div wire:loading wire:target="send,streamReply" class="flex items-center gap-2 text-sm text-zinc-500">
            <flux:icon.sparkles class="size-4 animate-pulse text-rose-500" />
            {{ __('Coach is typing…') }}
        </div>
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
            <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled" wire:target="send,streamReply">
                {{ __('Send') }}
            </flux:button>
        </div>
        @error('draft')
            <flux:text class="mt-1 text-xs text-rose-500">{{ $message }}</flux:text>
        @enderror
    </form>
    </flux:card>
</div>
