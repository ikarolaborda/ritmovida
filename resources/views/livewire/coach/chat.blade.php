<?php

use App\Enums\AiFeatureEnum;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Ai\QuotaDecision;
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
        unset($this->conversation);
    }

    /**
     * Persist the user message and clear the input, then hand off to the SSE
     * endpoint (via a browser event the Alpine component listens for) which
     * streams and persists the assistant reply. Keeping generation out of the
     * Livewire request avoids the streaming/header conflict and gives a live,
     * token-by-token reply.
     */
    public function send(): void
    {
        $this->validate(['draft' => ['required', 'string', 'min:1', 'max:4000']]);

        $conversation = $this->conversation();
        abort_unless($conversation !== null && $conversation->user_id === auth()->id(), 403);

        CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => trim($this->draft),
        ]);
        $conversation->touch();

        $this->draft = '';
        unset($this->conversation);

        $this->js('window.dispatchEvent(new CustomEvent("coach-stream-start", { detail: { id: '.$conversation->id.' } }))');
    }

    /**
     * The viewer's current AI quota for the coach_messages pool, for the usage meter under the input.
     */
    #[Computed]
    public function aiQuota(): QuotaDecision
    {
        return app(EnsureAiQuota::class)->evaluate(auth()->user(), AiFeatureEnum::CoachMessage);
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

<div class="space-y-6"
     x-data="coachChat({ base: @js(url('/coach/conversations')), csrf: @js(csrf_token()), errorText: @js(__('I couldn\'t reach the coach service.')) })"
     x-on:coach-stream-start.window="start($event.detail.id)">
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
                    @if ($message->role === 'assistant')
                        {{-- Coach replies are Markdown (the system prompt asks for it). Rendered
                             server-side with raw HTML stripped and unsafe links disallowed, so
                             only the coach's own formatting ever reaches the page. --}}
                        <div class="max-w-[80%] space-y-2 rounded-2xl bg-rose-50 px-4 py-2 text-sm leading-relaxed text-zinc-900 dark:bg-rose-500/10 dark:text-zinc-100 [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:border-rose-300 [&_blockquote]:pl-3 [&_code]:rounded [&_code]:bg-rose-100 [&_code]:px-1 [&_code]:py-0.5 [&_code]:text-xs dark:[&_code]:bg-rose-500/20 [&_h1]:text-base [&_h1]:font-semibold [&_h2]:text-base [&_h2]:font-semibold [&_h3]:font-semibold [&_li]:my-0.5 [&_ol]:list-decimal [&_ol]:pl-5 [&_pre]:overflow-x-auto [&_pre]:rounded [&_pre]:bg-rose-100 [&_pre]:p-2 dark:[&_pre]:bg-rose-500/20 [&_strong]:font-semibold [&_ul]:list-disc [&_ul]:pl-5">
                            {!! \Illuminate\Support\Str::markdown($message->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                        </div>
                    @else
                        <div class="max-w-[80%] rounded-2xl bg-zinc-100 px-4 py-2 text-sm leading-relaxed whitespace-pre-wrap text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100">{{ $message->content }}</div>
                    @endif
                </div>
            @empty
                <flux:text class="text-center text-sm text-zinc-500">
                    {{ __('Ask the coach about your trends, today\'s plate, or what to focus on next week.') }}
                </flux:text>
            @endforelse

            {{-- Live streamed assistant reply (token by token), replaced by the
                 persisted bubble once the stream finishes and Livewire refreshes. --}}
            <div x-show="streaming || buffer.length" class="flex gap-3" style="display: none;">
                <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-rose-500 text-xs font-medium text-white">HC</div>
                <div class="max-w-[80%] rounded-2xl bg-rose-50 px-4 py-2 text-sm leading-relaxed whitespace-pre-wrap text-zinc-900 dark:bg-rose-500/10 dark:text-zinc-100">
                    {{-- Thinking dots until the first token arrives, then the live text. --}}
                    <span x-show="streaming && ! buffer.length" class="inline-flex items-center gap-1 py-1">
                        <span class="size-1.5 animate-bounce rounded-full bg-rose-400"></span>
                        <span class="size-1.5 animate-bounce rounded-full bg-rose-400 [animation-delay:120ms]"></span>
                        <span class="size-1.5 animate-bounce rounded-full bg-rose-400 [animation-delay:240ms]"></span>
                    </span>
                    <span x-text="buffer"></span><span x-show="streaming && buffer.length" class="ml-0.5 inline-block animate-pulse">▍</span>
                </div>
            </div>

            <div x-show="error" class="flex items-center gap-3" style="display: none;">
                <span x-text="error" class="text-sm text-rose-500"></span>
                <flux:button size="xs" variant="ghost" x-on:click="retry()">{{ __('Retry') }}</flux:button>
            </div>
        </div>

        <form wire:submit="send" class="border-t border-zinc-200 pt-3 dark:border-zinc-800">
            <div class="flex items-end gap-2">
                <flux:textarea
                    wire:model="draft"
                    :placeholder="__('Ask anything…')"
                    rows="2"
                    class="flex-1"
                    x-on:keydown.enter.prevent="if (! streaming && ! $event.shiftKey) $wire.send()"
                />
                <flux:button type="submit" variant="primary" icon="paper-airplane" x-bind:disabled="streaming" wire:loading.attr="disabled" wire:target="send">
                    {{ __('Send') }}
                </flux:button>
            </div>
            @error('draft')
                <flux:text class="mt-1 text-xs text-rose-500">{{ $message }}</flux:text>
            @enderror
            <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="coach_messages" />
        </form>
    </flux:card>
</div>
