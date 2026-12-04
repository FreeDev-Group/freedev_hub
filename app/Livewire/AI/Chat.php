<?php

namespace App\Livewire\AI;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\AI\AIChatService;
use App\Services\AI\AISettings;
use App\Services\AI\AIUsageService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * FreeDev AI chat. Answers are generated on the AI queue; while one is pending
 * the page polls and renders the partially persisted answer.
 */
class Chat extends Component
{
    #[Locked]
    public ?int $conversationId = null;

    public string $prompt = '';

    public string $model = '';

    public string $title = '';

    #[Locked]
    public ?int $renamingId = null;

    #[Locked]
    public ?int $deletingId = null;

    public function mount(AISettings $settings, ?AiConversation $conversation = null): void
    {
        $this->authorize('create', AiConversation::class);

        if ($conversation?->exists) {
            $this->authorize('view', $conversation);
            $this->conversationId = $conversation->id;
        }

        $this->model = $settings->resolveModel($conversation?->model);
    }

    #[Computed]
    public function conversation(): ?AiConversation
    {
        return $this->conversationId
            ? AiConversation::ownedBy(Auth::user())->with('messages')->find($this->conversationId)
            : null;
    }

    /**
     * @return Collection<int, AiConversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        return AiConversation::ownedBy(Auth::user())
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'title', 'last_message_at']);
    }

    public function send(AIChatService $chat): void
    {
        $this->resetErrorBag('prompt');
        $conversation = $this->conversation;
        $message = $chat->ask(Auth::user(), $conversation, $this->prompt, $this->model);

        $this->prompt = '';

        if ($conversation === null) {
            $this->conversationId = $message->ai_conversation_id;
            $this->js('history.replaceState(history.state, "", '.json_encode(route('ai.index', $message->ai_conversation_id)).')');
        }

        unset($this->conversation, $this->conversations);
    }

    public function suggest(int $index): void
    {
        $this->prompt = $this->suggestions()[$index]['prompt'] ?? '';
        $this->js('$nextTick(() => document.getElementById("ai-prompt")?.focus())');
    }

    public function stop(int $messageId, AIChatService $chat): void
    {
        $chat->cancel(Auth::user(), $this->message($messageId));
        unset($this->conversation);
    }

    public function retry(int $messageId, AIChatService $chat): void
    {
        $this->resetErrorBag('prompt');
        $chat->retry(Auth::user(), $this->message($messageId));
        unset($this->conversation);
    }

    public function startRename(int $conversationId): void
    {
        $conversation = $this->owned($conversationId);
        $this->renamingId = $conversation->id;
        $this->title = $conversation->title;
        $this->resetErrorBag('title');
        Flux::modal('ai-rename')->show();
    }

    public function rename(AIChatService $chat): void
    {
        $this->resetErrorBag('title');
        $chat->rename(Auth::user(), $this->owned((int) $this->renamingId), $this->title);
        $this->renamingId = null;
        unset($this->conversation, $this->conversations);
        Flux::modal('ai-rename')->close();
        Flux::toast(__('Conversation renamed.'), variant: 'success');
    }

    public function confirmDelete(int $conversationId): void
    {
        $this->deletingId = $this->owned($conversationId)->id;
        Flux::modal('ai-delete')->show();
    }

    public function delete(AIChatService $chat): void
    {
        $conversationId = (int) $this->deletingId;
        $chat->delete(Auth::user(), $this->owned($conversationId));
        $this->deletingId = null;
        Flux::modal('ai-delete')->close();
        Flux::toast(__('Conversation deleted.'), variant: 'success');

        if ($conversationId === $this->conversationId) {
            $this->redirectRoute('ai.index', navigate: true);

            return;
        }

        unset($this->conversations);
    }

    public function deleteAll(AIChatService $chat): void
    {
        $this->authorize('create', AiConversation::class);
        $chat->deleteAll(Auth::user());
        Flux::toast(__('All conversations deleted.'), variant: 'success');
        $this->redirectRoute('ai.index', navigate: true);
    }

    /**
     * @return list<array{icon: string, title: string, prompt: string}>
     */
    public function suggestions(): array
    {
        return [
            ['icon' => 'code-bracket', 'title' => __('Explain a concept'), 'prompt' => __('Explain the difference between an interface and an abstract class, with a short example.')],
            ['icon' => 'bug-ant', 'title' => __('Debug my code'), 'prompt' => __("Help me understand why this code doesn't work. Guide me step by step instead of giving the full solution:\n\n```\n\n```")],
            ['icon' => 'clipboard-document-check', 'title' => __('Understand an assignment'), 'prompt' => __('Help me understand this task and break it into small steps. Ask me questions if something is unclear:')],
            ['icon' => 'magnifying-glass-circle', 'title' => __('Review my code'), 'prompt' => __("Review this code for readability, bugs and security. Explain each remark:\n\n```\n\n```")],
            ['icon' => 'academic-cap', 'title' => __('Plan my learning'), 'prompt' => __('Suggest a 4-week learning plan to become comfortable with Git and pull requests.')],
            ['icon' => 'beaker', 'title' => __('Write tests'), 'prompt' => __('How should I start writing automated tests for a Laravel controller? Show a minimal example.')],
        ];
    }

    public function render(AISettings $settings, AIUsageService $usage, AIChatService $chat): View
    {
        $messages = $this->conversation?->messages ?? collect();
        $pending = $messages->first(fn (AiMessage $m) => $m->status->isPending());

        return view('livewire.ai.chat', [
            'messages' => $messages,
            'pending' => $pending,
            'queuePosition' => $pending?->status->value === 'queued' ? $chat->queuePosition($pending) : null,
            'lastMessageId' => $messages->last()?->id,
            'models' => $settings->models(),
            'remaining' => $usage->remainingToday(Auth::user()),
            'dailyLimit' => $settings->dailyUserLimit(),
            'maxCharacters' => (int) config('ai.limits.prompt_characters'),
            'retentionDays' => $settings->retentionDays(),
        ])->title(__('FreeDev AI'));
    }

    private function message(int $messageId): AiMessage
    {
        return AiMessage::whereKey($messageId)
            ->whereHas('conversation', fn ($q) => $q->where('user_id', Auth::id()))
            ->with('conversation')
            ->firstOrFail();
    }

    private function owned(int $conversationId): AiConversation
    {
        return AiConversation::ownedBy(Auth::user())->findOrFail($conversationId);
    }
}
