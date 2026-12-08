@php
    $statusValue = $match->status->value ?? $match->status;
    $reviewTone = ($statusValue === 'disputed' && ! empty($disputeReviewStatus))
        ? ($disputeReviewStatus['tone'] ?? null)
        : null;

    $statusColors = [
        'pending' => 'bg-zinc-800 text-zinc-400 border-zinc-700',
        'ready' => 'bg-blue-950/30 text-blue-400 border-blue-900/40',
        'in_progress' => 'bg-violet-950/40 text-violet-300 border-violet-850/60 animate-pulse',
        'result_submitted' => 'bg-amber-950/30 text-amber-400 border-amber-900/40',
        'waiting_for_confirmation' => 'bg-amber-950/30 text-amber-400 border-amber-900/40',
        'disputed' => 'bg-red-950/30 text-red-400 border-red-900/40 shadow-sm shadow-red-500/5',
        'completed' => 'bg-emerald-950/30 text-emerald-400 border-emerald-900/40',
        'forfeited' => 'bg-zinc-800 text-zinc-400 border-zinc-700',
    ];

    $colorClass = match ($reviewTone) {
        'pending' => 'bg-cyan-950/40 text-cyan-300 border-cyan-500/45 animate-pulse shadow-sm shadow-cyan-500/10',
        'resubmit' => 'bg-rose-950/45 text-rose-200 border-rose-500/50 animate-pulse shadow-sm shadow-rose-500/15',
        'waiting' => 'bg-indigo-950/40 text-indigo-300 border-indigo-500/40',
        'escalated' => 'bg-amber-950/40 text-amber-300 border-amber-500/45',
        default => $statusColors[$statusValue] ?? 'bg-zinc-800 text-zinc-400 border-zinc-700',
    };
@endphp
<span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-widest border rounded-full px-4 py-1.5 {{ $colorClass }}">
    @if($reviewTone === 'pending')
        <span class="h-2.5 w-2.5 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin" aria-hidden="true"></span>
        {{ $disputeReviewStatus['badge'] ?? __('Under Automated Review') }}
    @elseif($reviewTone !== null)
        {{ $disputeReviewStatus['badge'] }}
    @elseif((int) $match->tournament->workflow_version === 2 && $statusValue === 'waiting_for_confirmation')
        Waiting for opponent result
    @else
        {{ $statusValue === 'ready' ? ($match->tournament->status === \App\Shared\Enums\TournamentStatus::ONGOING ? __('Starting') : __('Scheduled')) : $match->status->label() }}
    @endif
</span>
