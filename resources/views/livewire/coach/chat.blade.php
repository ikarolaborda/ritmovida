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
        <flux:heading level="1" size="xl">{{ __('Health Coach') }}</flux:heading>
        <flux:text>{{ __('Ask anything about your trends, diet, or training.') }}</flux:text>
    </header>

    <flux:card class="flex h-[clamp(29rem,calc(100dvh-17rem),52rem)] min-w-0 flex-col lg:h-[clamp(32rem,calc(100dvh-14rem),56rem)]">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-4 dark:border-zinc-800">
            <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Conversation') }}</flux:heading>
            <flux:button
                x-on:click="error = ''; lastId = null; $wire.startNewConversation()"
                x-bind:disabled="streaming"
                wire:loading.attr="disabled"
                size="sm"
                icon="plus"
            >{{ __('New') }}</flux:button>
        </div>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto py-4 pe-1" id="coach-transcript"
             role="log" aria-label="{{ __('Conversation') }}"
             x-init="
                const toBottom = () => { $el.scrollTop = $el.querySelector('[data-coach-prompt]') ? 0 : $el.scrollHeight };
                new MutationObserver(toBottom).observe($el, { childList: true, subtree: true, characterData: true });
                $nextTick(toBottom);
             ">
            @forelse ($this->conversation?->messages ?? [] as $message)
                <div wire:key="message-{{ $message->id }}" @class([
                    'flex items-start gap-2.5',
                    'flex-row-reverse' => $message->role === 'user',
                ])>
                    @if ($message->role === 'assistant')
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                            <flux:icon.sparkles class="size-4" />
                            <span class="sr-only">{{ __('Coach') }}</span>
                        </span>
                        {{-- Render only safe Markdown from the coach. Member messages below stay plain text. --}}
                        <div class="min-w-0 max-w-[85%] space-y-2 rounded-2xl rounded-tl-sm bg-zinc-100 px-4 py-3 text-sm leading-relaxed wrap-anywhere text-zinc-950 sm:max-w-[75%] dark:bg-zinc-800 dark:text-zinc-100 [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:border-blue-300 [&_blockquote]:pl-3 [&_code]:rounded [&_code]:bg-zinc-200 [&_code]:px-1 [&_code]:py-0.5 [&_code]:text-xs dark:[&_code]:bg-zinc-700 [&_h1]:text-base [&_h1]:font-semibold [&_h2]:text-base [&_h2]:font-semibold [&_h3]:font-semibold [&_li]:my-0.5 [&_ol]:list-decimal [&_ol]:pl-5 [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-zinc-200 [&_pre]:p-2 dark:[&_pre]:bg-zinc-700 [&_strong]:font-semibold [&_ul]:list-disc [&_ul]:pl-5">
                            {!! \Illuminate\Support\Str::markdown($message->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                        </div>
                    @else
                        <div class="max-w-[85%] rounded-2xl rounded-tr-sm bg-zinc-950 px-4 py-3 text-sm leading-relaxed whitespace-pre-wrap text-white wrap-anywhere sm:max-w-[75%] dark:bg-zinc-100 dark:text-zinc-950">{{ $message->content }}</div>
                    @endif
                </div>
            @empty
                <div class="mx-auto flex min-h-full max-w-lg flex-col items-center justify-center gap-4" wire:key="empty-chat-{{ $conversationId }}">
                    <div class="hidden size-12 shrink-0 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue) sm:grid">
                        <flux:icon.sparkles class="size-6" />
                    </div>
                    <flux:text class="max-w-80 text-center">
                        {{ __('Ask the coach about your trends, today\'s plate, or what to focus on next week.') }}
                    </flux:text>
                    <div class="grid w-full gap-2">
                        @foreach ([__('What trends stand out in my measurements?'), __('How balanced were my meals today?'), __('What should I focus on next week?')] as $prompt)
                            <button
                                type="button"
                                data-coach-prompt
                                x-on:click="$wire.draft = $el.textContent.trim(); $refs.composer.focus()"
                                class="flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-2xl bg-zinc-50 px-4 py-2 text-left text-sm font-medium hover:bg-zinc-100 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                            >
                                {{ $prompt }}
                                <flux:icon.arrow-up-right class="size-4 shrink-0 text-(--rv-blue)" />
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforelse

            <div x-show="streaming || buffer.length" class="flex gap-2.5" style="display: none;">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                    <flux:icon.sparkles class="size-4" />
                </span>
                <div class="max-w-[85%] rounded-2xl rounded-tl-sm bg-zinc-100 px-4 py-3 text-sm leading-relaxed whitespace-pre-wrap wrap-anywhere sm:max-w-[75%] dark:bg-zinc-800"><span x-show="streaming && ! buffer.length" class="inline-flex items-center gap-1 py-1">
                        <span class="sr-only">{{ __('Coach is typing…') }}</span>
                        @foreach (['', '[animation-delay:120ms]', '[animation-delay:240ms]'] as $delay)
                            <span class="size-1.5 rounded-full bg-(--rv-blue) motion-safe:animate-bounce {{ $delay }}"></span>
                        @endforeach
                    </span><span x-text="buffer"></span><span x-show="streaming && buffer.length" class="ml-0.5 inline-block motion-safe:animate-pulse">▍</span></div>
            </div>

            <div x-show="error" class="flex flex-wrap items-center gap-3" style="display: none;" role="alert">
                <span x-text="error" class="text-sm text-rose-600 dark:text-rose-400"></span>
                <flux:button size="sm" icon="arrow-path" x-on:click="retry()">{{ __('Retry') }}</flux:button>
            </div>
        </div>

        <form wire:submit="send" class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
            <div class="flex items-center gap-2">
                <flux:textarea
                    wire:model="draft"
                    x-ref="composer"
                    :placeholder="__('Ask anything…')"
                    :aria-label="__('Ask anything…')"
                    rows="2"
                    class="max-h-32 min-w-0 flex-1"
                    maxlength="4000"
                    required
                    x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); if (! streaming) $el.form.requestSubmit() }"
                />
                <flux:button type="submit" variant="primary" icon="arrow-up" :aria-label="__('Send')" class="w-10! shrink-0 rounded-full! sm:w-auto!" x-bind:disabled="streaming" wire:loading.attr="disabled" wire:target="send">
                    <span class="hidden sm:inline">{{ __('Send') }}</span>
                </flux:button>
            </div>
            <flux:error name="draft" />
            <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="coach_messages" />
        </form>
    </flux:card>
</div>
