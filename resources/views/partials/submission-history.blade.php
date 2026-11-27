{{-- Submission attempts with evidence and the mentor's decision. Expects $submissions (with evidences, submitter, review.reviewer). --}}
@if ($submissions->isEmpty())
    <flux:text size="sm">{{ __('Nothing submitted yet.') }}</flux:text>
@else
    <ol class="space-y-4">
        @foreach ($submissions as $submission)
            <li class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="submission-{{ $submission->id }}">
                <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                    <x-ui.badge :value="$submission->status" />
                    <span>{{ __('Submitted by :name, :date', ['name' => $submission->submitter->name, 'date' => $submission->submitted_at->isoFormat('lll')]) }}</span>
                </div>
                @if ($submission->note)
                    <p class="mt-2 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $submission->note }}</p>
                @endif
                @if ($submission->evidences->isNotEmpty())
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($submission->evidences as $evidence)
                            <li class="flex items-center gap-2">
                                <flux:icon :icon="$evidence->isFile() ? 'paper-clip' : 'link'" variant="micro" class="shrink-0 text-zinc-400" />
                                @if ($evidence->isFile())
                                    <a href="{{ route('evidence.show', $evidence) }}" class="truncate text-accent-content hover:underline">{{ $evidence->original_name }}</a>
                                @else
                                    <a href="{{ $evidence->url }}" target="_blank" rel="noopener noreferrer" class="truncate text-accent-content hover:underline">{{ $evidence->url }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($submission->review)
                    <div @class(['mt-3 rounded-md px-3 py-2 text-sm',
                        'bg-emerald-50 dark:bg-emerald-500/10' => $submission->review->decision === \App\Enums\ReviewDecision::Approved,
                        'bg-red-50 dark:bg-red-500/10' => $submission->review->decision !== \App\Enums\ReviewDecision::Approved])>
                        <div class="text-xs font-medium text-zinc-600 dark:text-zinc-300">
                            {{ $submission->review->decision->label() }} · {{ $submission->review->reviewer->name }} · {{ $submission->review->reviewed_at->isoFormat('lll') }}
                        </div>
                        @if ($submission->review->feedback)
                            <p class="mt-1 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $submission->review->feedback }}</p>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
@endif
