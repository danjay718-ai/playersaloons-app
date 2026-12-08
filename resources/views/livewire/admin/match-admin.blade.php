<div x-data="{
    ...adminDisputeRealtime($wire),
    activeTab: 'tournament',
    rulingNotice: '',
    disputeOpen: $wire.entangle('showDisputeModal'),
    disputeId: $wire.entangle('selectedDisputeId'),
    openDispute(id) {
        this.disputeId = id;
        this.disputeOpen = true;
        this.$wire.$set('resolution', '', false);
        this.$wire.$set('complianceUserId', '', false);
        this.$wire.$set('complianceBanDays', 7, false);
        this.$wire.$set('complianceBanReason', '', false);
        this.$wire.$set('balancePenalty', '0.00', false);
    }
}" @if($hasPendingAiReviews ?? false) wire:poll.5s.visible @endif @dispute-ruling-saved.window="rulingNotice = $event.detail.message; setTimeout(() => rulingNotice = '', 6000)">
    <div x-show="rulingNotice" x-cloak x-text="rulingNotice" role="status" aria-live="polite" class="fixed right-4 top-4 z-[100] max-w-sm rounded-xl border border-emerald-500/50 bg-slate-950 p-4 text-sm font-semibold text-emerald-300 shadow-xl"></div>
    <div class="mb-6 inline-flex max-w-full gap-1 rounded-xl border border-slate-800 bg-slate-900/70 p-1" role="tablist" aria-label="Match type">
        <button type="button" id="tournament-matches-tab" x-ref="tournamentTab"
                role="tab" aria-controls="tournament-matches-panel"
                :aria-selected="activeTab === 'tournament'"
                :tabindex="activeTab === 'tournament' ? 0 : -1"
                @click="activeTab = 'tournament'"
                @keydown.arrow-right.prevent="activeTab = 'h2h'; $refs.h2hTab.focus()"
                @keydown.arrow-left.prevent="activeTab = 'h2h'; $refs.h2hTab.focus()"
                :class="activeTab === 'tournament' ? 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30 shadow-sm' : 'border-transparent text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                class="inline-flex items-center justify-center gap-2 rounded-lg border px-4 py-2.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400">
            <i data-lucide="trophy" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
            {{ __('Tournament') }}
        </button>
        <button type="button" id="h2h-matches-tab" x-ref="h2hTab"
                role="tab" aria-controls="h2h-matches-panel"
                :aria-selected="activeTab === 'h2h'"
                :tabindex="activeTab === 'h2h' ? 0 : -1"
                @click="activeTab = 'h2h'"
                @keydown.arrow-right.prevent="activeTab = 'tournament'; $refs.tournamentTab.focus()"
                @keydown.arrow-left.prevent="activeTab = 'tournament'; $refs.tournamentTab.focus()"
                :class="activeTab === 'h2h' ? 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30 shadow-sm' : 'border-transparent text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                class="inline-flex items-center justify-center gap-2 rounded-lg border px-4 py-2.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400">
            <i data-lucide="swords" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
            {{ __('Head-to-Head') }}
        </button>
    </div>

    {{-- ─── Top Filter Bar ───────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'tournament'" class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-6">
        <div class="flex flex-wrap items-center gap-2 w-full">
            {{-- Search (debounced 400ms so it doesn't fire on every keystroke) --}}
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-500 pointer-events-none"></i>
                <input type="text"
                       wire:model.live.debounce.400ms="search"
                       placeholder="Search tournament or player..."
                       class="bg-slate-900 border border-slate-800 rounded-lg pl-8 pr-4 py-2 text-xs text-slate-100 placeholder-slate-500 focus:outline-none focus:border-indigo-500 w-56">
            </div>

            {{-- Status filter --}}
            <select wire:model.live="statusFilter"
                    class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-indigo-500">
                <option value="">All Statuses</option>
                @foreach(\App\Shared\Enums\MatchStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ str_replace('_', ' ', strtoupper($status->name)) }}</option>
                @endforeach
            </select>

            {{-- Game filter --}}
            <select wire:model.live="gameFilter"
                    class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-indigo-500">
                <option value="">All Games</option>
                @foreach($games as $game)
                    <option value="{{ $game->id }}">{{ $game->translations->first()?->name ?? $game->slug }}</option>
                @endforeach
            </select>

            {{-- Disputes only toggle --}}
            <label class="inline-flex items-center cursor-pointer bg-slate-900 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-300 gap-2">
                <input type="checkbox" wire:model.live="disputeFilter" class="sr-only peer">
                <div class="relative w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-slate-400 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-red-600 peer-checked:after:bg-white"></div>
                <span class="font-semibold text-slate-300">Disputes Only</span>
            </label>

            {{-- Per-page --}}
            <select wire:model.live="perPage"
                    class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-indigo-500">
                <option value="15">15 / page</option>
                <option value="25">25 / page</option>
                <option value="50">50 / page</option>
            </select>
        </div>
    </div>

    {{-- Flash messages --}}
    @if(session()->has('success'))
        <div class="bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 px-4 py-3 rounded-lg text-sm mb-6 flex items-center gap-2">
            <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="bg-red-500/10 border border-red-500/20 text-red-400 px-4 py-3 rounded-lg text-sm mb-6 flex items-center gap-2">
            <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- ─── Matches Table ────────────────────────────────────────────────────── --}}
    <section id="tournament-matches-panel" role="tabpanel" aria-labelledby="tournament-matches-tab" tabindex="0" x-show="activeTab === 'tournament'">
    <div class="bg-[#0f172a] border border-slate-800 rounded-xl overflow-hidden shadow-sm mb-6 relative">
        {{-- Table loading overlay --}}
        <div wire:loading.flex wire:target="search,statusFilter,gameFilter,disputeFilter,perPage,gotoPage,previousPage,nextPage"
             class="absolute inset-0 bg-slate-950/60 backdrop-blur-[1px] z-10 items-center justify-center rounded-xl">
            <div class="flex items-center gap-2 text-slate-400 text-xs">
                <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
                </svg>
                Loading…
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-slate-400 uppercase text-[10px] font-bold">
                        <th class="p-4">Tournament / Game / Round</th>
                        <th class="p-4">Player A</th>
                        <th class="p-4">Player B</th>
                        <th class="p-4">Winner</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Updated</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/50">
                    @forelse($matches as $match)
                        <tr class="{{ $match->status->value === 'disputed' ? 'bg-red-950/25 hover:bg-red-950/40 border-l-2 border-red-500' : 'hover:bg-slate-900/40 border-l-2 border-transparent' }} transition-colors" wire:key="match-{{ $match->id }}">
                            <td class="p-4">
                                <span class="block font-semibold text-slate-200 hover:text-indigo-400 cursor-pointer transition-colors"
                                      wire:click="selectMatch({{ $match->id }})">
                                    {{ $match->tournament->name }}
                                </span>
                                <span class="block text-[10px] text-indigo-400/70 mt-0.5">
                                    {{ $match->tournament->game->translations->first()?->name ?? $match->tournament->game->slug ?? '—' }}
                                </span>
                                <span class="block text-[10px] text-slate-500 font-normal">
                                    Round {{ $match->round->round_number ?? 'N/A' }}
                                </span>
                            </td>
                            <td class="p-4 text-slate-300">
                                @if($match->playerARegistration?->user)
                                    <span class="font-semibold">{{ $match->playerARegistration->user->username }}</span>
                                @else
                                    <span class="text-slate-600 italic">TBD</span>
                                @endif
                            </td>
                            <td class="p-4 text-slate-300">
                                @if($match->playerBRegistration?->user)
                                    <span class="font-semibold">{{ $match->playerBRegistration->user->username }}</span>
                                @else
                                    <span class="text-slate-600 italic">TBD</span>
                                @endif
                            </td>
                            <td class="p-4 font-bold">
                                @if($match->winnerRegistration?->user)
                                    <span class="text-emerald-400">{{ $match->winnerRegistration->user->username }}</span>
                                @else
                                    <span class="text-slate-600 font-normal">—</span>
                                @endif
                            </td>
                            <td class="p-4">
                                @php
                                    $statusColors = [
                                        'pending'          => 'bg-slate-800 text-slate-400 border-slate-700',
                                        'ready'            => 'bg-blue-500/10 text-blue-400 border-blue-500/20',
                                        'in_progress'      => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                                        'waiting_for_confirmation' => 'bg-purple-500/10 text-purple-400 border-purple-500/20',
                                        'result_submitted' => 'bg-purple-500/10 text-purple-400 border-purple-500/20',
                                        'completed'        => 'bg-indigo-500/10 text-indigo-400 border-indigo-500/20',
                                        'disputed'         => 'bg-red-500/10 text-red-400 border-red-500/20 animate-pulse',
                                        'forfeited'        => 'bg-slate-700 text-slate-400 border-slate-600',
                                    ];
                                    $col = $statusColors[$match->status->value] ?? 'bg-slate-800 text-slate-400 border-slate-700';
                                @endphp
                                @php
                                    $rowDispute = $match->relationLoaded('disputes')
                                        ? ($match->disputes->first(fn ($d) => in_array($d->status->value, ['open', 'under_review'], true)) ?? $match->disputes->sortByDesc('id')->first())
                                        : null;
                                    $rowAi = $rowDispute?->latestAiAnalysis;
                                @endphp
                                <span class="inline-flex px-2 py-0.5 rounded border text-[9px] font-bold uppercase {{ $col }}">
                                    {{ str_replace('_', ' ', $match->status->value) }}
                                </span>
                                @if($rowAi)
                                    @php
                                        $rowAiInProgress = $rowAi->isInProgress();
                                        $rowAiClass = match (true) {
                                            $rowAiInProgress => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35 animate-pulse',
                                            $rowAi->status === 'completed' && $rowAi->auto_resolved_at !== null => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/25',
                                            $rowAi->auto_resolve_blocked_reason === 'awaiting_player_resubmission' => 'bg-rose-500/15 text-rose-300 border-rose-500/35',
                                            $rowAi->auto_resolve_blocked_reason === 'resubmission_failed_admin_review' => 'bg-red-500/15 text-red-300 border-red-500/35',
                                            $rowAi->status === 'completed' => 'bg-amber-500/10 text-amber-300 border-amber-500/25',
                                            default => 'bg-red-500/10 text-red-300 border-red-500/25',
                                        };
                                    @endphp
                                    <span title="{{ $rowAi->escalationReasonSummary() ?? $rowAi->shortEscalationLabel() }}"
                                          class="mt-1 inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[9px] font-bold {{ $rowAiClass }}">
                                        @if($rowAiInProgress)
                                            <span class="h-2.5 w-2.5 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin shrink-0" aria-hidden="true"></span>
                                        @else
                                            <i data-lucide="sparkles" class="h-2.5 w-2.5 shrink-0"></i>
                                        @endif
                                        {{ $rowAi->shortEscalationLabel() }}
                                    </span>
                                @endif
                            </td>
                            <td class="p-4 text-slate-500 text-[10px]">
                                {{ $match->updated_at->diffForHumans() }}
                            </td>
                            <td class="p-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    {{-- Details --}}
                                    <button wire:click="selectMatch({{ $match->id }})"
                                            wire:loading.attr="disabled" wire:target="selectMatch({{ $match->id }})"
                                            class="p-1.5 text-slate-400 hover:text-white bg-slate-800 hover:bg-slate-700 rounded-lg transition-colors"
                                            title="View Details">
                                        <i data-lucide="eye" class="w-4 h-4"></i>
                                    </button>

                                    {{-- Quick dispute badge (opens detail modal) --}}
                                    @if(isset($match->disputes) && $match->disputes->whereIn('status', [\App\Shared\Enums\DisputeStatus::OPEN, \App\Shared\Enums\DisputeStatus::UNDER_REVIEW])->first())
                                        <button wire:click="selectMatch({{ $match->id }})"
                                                class="p-1.5 text-red-400 hover:text-white bg-red-950/40 hover:bg-red-900/60 border border-red-900/50 rounded-lg transition-colors"
                                                title="View Dispute">
                                            <i data-lucide="shield-alert" class="w-4 h-4"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-10 text-center text-slate-600 italic">
                                No matches found for these filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div>{{ $matches->links('vendor.livewire.custom-pagination') }}</div>
    </section>

    {{-- ─── H2H Dispute Queue ───────────────────────────────────────────────── --}}
    <section id="h2h-matches-panel" role="tabpanel" aria-labelledby="h2h-matches-tab" tabindex="0" x-show="activeTab === 'h2h'" x-cloak>
    <div class="bg-[#0f172a] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-slate-800 bg-[#0b0f19] flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i data-lucide="swords" class="w-4 h-4 text-red-400"></i>
                <h3 class="text-xs font-bold text-slate-200 uppercase tracking-wider">Head-to-Head Dispute Queue</h3>
            </div>
            <span class="text-[10px] font-bold text-slate-500">{{ $h2hDisputes->count() }} open</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-slate-400 uppercase text-[10px] font-bold">
                        <th class="p-4">Game / Stake</th>
                        <th class="p-4">Creator</th>
                        <th class="p-4">Opponent</th>
                        <th class="p-4">Submitted Winner</th>
                        <th class="p-4">Disputed By</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/50">
                    @forelse($h2hDisputes as $h2h)
                        @php
                            $h2hGameName = $h2h->game->translations->first()?->name ?? $h2h->game->slug;
                        @endphp
                        <tr class="bg-red-950/25 hover:bg-red-950/40 border-l-2 border-red-500 transition-colors" wire:key="h2h-dispute-{{ $h2h->id }}">
                            <td class="p-4">
                                <span class="block font-semibold text-slate-200">{{ $h2hGameName }}</span>
                                <span class="block text-[10px] text-emerald-400 mt-0.5">@currencySymbol{{ number_format((float) $h2h->stake_amount, 2) }} each</span>
                                @if($h2h->platform)
                                    <span class="block text-[10px] text-slate-500 mt-0.5">{{ $h2h->platform->name }}</span>
                                @endif
                            </td>
                            <td class="p-4 text-slate-300">
                                <span class="font-semibold">{{ $h2h->creator?->username }}</span>
                                <span class="block text-[10px] text-slate-500">{{ $h2h->creator_game_handle }}</span>
                            </td>
                            <td class="p-4 text-slate-300">
                                <span class="font-semibold">{{ $h2h->opponent?->username }}</span>
                                <span class="block text-[10px] text-slate-500">{{ $h2h->opponent_game_handle }}</span>
                            </td>
                            <td class="p-4 text-slate-300">
                                <span class="font-semibold">{{ $h2h->winner?->username ?? '—' }}</span>
                                @if($h2h->resultSubmitter)
                                    <span class="block text-[10px] text-slate-500">by {{ $h2h->resultSubmitter->username }}</span>
                                @endif
                            </td>
                            <td class="p-4 text-red-300">
                                <span class="font-semibold">{{ $h2h->disputer?->username ?? '—' }}</span>
                                @if($h2h->updated_at)
                                    <span class="block text-[10px] text-slate-500">{{ $h2h->updated_at->diffForHumans() }}</span>
                                @endif
                            </td>
                            <td class="p-4 text-right">
                                <button wire:click="openH2HDisputeModal({{ $h2h->id }})"
                                        class="inline-flex items-center gap-1.5 bg-red-600/90 hover:bg-red-500 text-white font-bold text-[10px] uppercase tracking-wider px-3 py-1.5 rounded-lg transition-colors">
                                    <i data-lucide="gavel" class="w-3.5 h-3.5"></i>
                                    Review
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-slate-600 italic">
                                No open head-to-head disputes.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    </section>

    {{-- ─── Detail Modal ─────────────────────────────────────────────────────── --}}
    @if($showDetailModal && $this->selectedMatch)
        @php
            $selectedMatch = $this->selectedMatch;
            $activeDispute = $selectedMatch->disputes->first(fn ($dispute) => in_array($dispute->status->value, ['open', 'under_review'], true));
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" wire:click="closeDetailModal"></div>
            <div class="bg-[#0f172a] border border-slate-800 rounded-xl max-w-2xl w-full overflow-hidden shadow-2xl relative z-10 max-h-[85vh] flex flex-col"
                 wire:key="detail-modal-{{ $selectedMatch->id }}" x-data="{ detailTab: 'match' }">

                {{-- Header --}}
                <div class="px-6 py-4 border-b border-slate-800 bg-[#0b0f19] flex justify-between items-start shrink-0">
                    <div>
                        <h3 class="text-sm font-bold text-slate-200 uppercase tracking-wider">Match Details</h3>
                        <p class="text-[9px] text-slate-500 font-mono mt-0.5">{{ $selectedMatch->uuid }}</p>
                    </div>
                    <button wire:click="closeDetailModal" class="text-slate-400 hover:text-white transition-colors mt-0.5">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <nav class="flex gap-2 border-b border-slate-800 px-6 py-3 shrink-0" aria-label="{{ __('Match detail sections') }}">
                    <button type="button" @click="detailTab = 'match'" :aria-pressed="detailTab === 'match'" :class="detailTab === 'match' ? 'bg-indigo-600 text-white' : 'text-slate-400'" class="rounded-lg px-3 py-2 text-xs font-bold">{{ __('Match Details') }}</button>
                    <button type="button" @click="detailTab = 'history'" :aria-pressed="detailTab === 'history'" :class="detailTab === 'history' ? 'bg-indigo-600 text-white' : 'text-slate-400'" class="rounded-lg px-3 py-2 text-xs font-bold">{{ __('Dispute History') }} ({{ $selectedMatch->disputes->count() }})</button>
                </nav>

                {{-- Each tab keeps its own scroll position. --}}
                <div x-show="detailTab === 'match'" class="p-6 overflow-y-auto space-y-5 flex-grow text-xs">

                    {{-- VS card --}}
                    <div class="grid grid-cols-3 items-center bg-[#0b0f19] border border-slate-800 rounded-xl p-4 text-center">
                        <div>
                            <span class="text-[9px] text-slate-500 font-bold block uppercase tracking-wider">PLAYER A</span>
                            <p class="text-sm font-bold text-slate-200 mt-1">
                                {{ $selectedMatch->playerARegistration?->user->username ?? 'TBD' }}
                            </p>
                            @if($selectedMatch->winner_registration_id === $selectedMatch->player_a_registration_id && $selectedMatch->winner_registration_id !== null)
                                <span class="inline-block mt-2 px-2 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded font-bold uppercase text-[9px]">WINNER</span>
                            @endif
                        </div>
                        <div class="flex flex-col items-center gap-2">
                            <span class="text-xs font-black text-slate-700 font-mono">VS</span>
                            <span class="inline-block px-2 py-0.5 rounded border text-[9px] font-bold uppercase
                                  {{ $selectedMatch->status->value === 'disputed' ? 'bg-red-500/10 text-red-400 border-red-500/20 animate-pulse' : 'bg-slate-800 text-slate-400 border-slate-700' }}">
                                {{ str_replace('_', ' ', $selectedMatch->status->value) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[9px] text-slate-500 font-bold block uppercase tracking-wider">PLAYER B</span>
                            <p class="text-sm font-bold text-slate-200 mt-1">
                                {{ $selectedMatch->playerBRegistration?->user->username ?? 'TBD' }}
                            </p>
                            @if($selectedMatch->winner_registration_id === $selectedMatch->player_b_registration_id && $selectedMatch->winner_registration_id !== null)
                                <span class="inline-block mt-2 px-2 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded font-bold uppercase text-[9px]">WINNER</span>
                            @endif
                        </div>
                    </div>

                    {{-- Tournament & Round info --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-slate-900/40 border border-slate-800 p-3 rounded-lg">
                            <span class="text-slate-500 font-medium block">Tournament</span>
                            <span class="text-slate-200 font-semibold mt-0.5 block">{{ $selectedMatch->tournament->name }}</span>
                            <span class="text-indigo-400/70 text-[10px] block mt-0.5">
                                {{ $selectedMatch->tournament->game->translations->first()?->name ?? $selectedMatch->tournament->game->slug }}
                            </span>
                        </div>
                        <div class="bg-slate-900/40 border border-slate-800 p-3 rounded-lg">
                            <span class="text-slate-500 font-medium block">Round</span>
                            <span class="text-slate-200 font-semibold mt-0.5 block">Round {{ $selectedMatch->round->round_number ?? 'N/A' }}</span>
                        </div>
                    </div>

                    {{-- AI Review & Escalation Summary on Match Details tab --}}
                    @php
                        $detailAiDispute = $activeDispute ?? $selectedMatch->disputes->sortByDesc('id')->first();
                        $detailAi = $detailAiDispute?->latestAiAnalysis;
                        $detailPlayerA = $selectedMatch->playerARegistration?->user?->username;
                        $detailPlayerB = $selectedMatch->playerBRegistration?->user?->username;
                    @endphp
                    @if($detailAi)
                        <div class="rounded-xl border border-indigo-500/25 bg-indigo-950/20 p-4 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    @if($detailAi->isInProgress())
                                        <span class="h-3.5 w-3.5 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin shrink-0" aria-hidden="true"></span>
                                    @else
                                        <i data-lucide="sparkles" class="h-4 w-4 text-indigo-400"></i>
                                    @endif
                                    <span class="font-bold uppercase tracking-wider text-indigo-300">{{ $detailAi->isInProgress() ? __('AI Reviewing in Real Time…') : __('Reviewed by AI') }}</span>
                                    <span class="rounded border px-2 py-0.5 text-[9px] font-bold uppercase {{ $detailAi->isInProgress() ? 'border-cyan-500/40 bg-cyan-500/15 text-cyan-300 animate-pulse' : ($detailAi->auto_resolved_at ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300' : ($detailAi->status === 'failed' || $detailAi->auto_resolve_blocked_reason === 'resubmission_failed_admin_review' ? 'border-red-500/30 bg-red-500/15 text-red-300' : 'border-amber-500/30 bg-amber-500/15 text-amber-300')) }}">
                                        {{ $detailAi->shortEscalationLabel() }}
                                    </span>
                                </div>
                                <span class="text-[10px] text-slate-400">{{ $detailAi->provider }} · {{ $detailAi->model }} · v{{ $detailAi->analysis_version }}</span>
                            </div>

                            @if($detailAi->escalationReasonSummary())
                                <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-200">
                                    <span class="font-bold uppercase tracking-wider text-amber-300">{{ $detailAi->auto_resolve_blocked_reason === 'awaiting_player_resubmission' ? __('AI Review Status') : __('Why Escalated') }}:</span>
                                    {{ $detailAi->escalationReasonSummary() }}
                                </div>
                            @endif

                            @if($detailAi->status === 'completed')
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-lg border border-slate-700 bg-slate-900/70 px-2.5 py-1 text-[10px] font-bold text-slate-200">
                                        {{ __('AI Result') }}: {{ $detailAi->suggestedOutcomeLabel($detailPlayerA, $detailPlayerB) }}
                                    </span>
                                    <span class="rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-2.5 py-1 font-mono text-[10px] font-bold text-cyan-300">
                                        {{ number_format((float) $detailAi->confidence * 100, 1) }}% {{ __('Confidence') }}
                                    </span>
                                    @foreach($detailAi->flaggedSideLabels($detailPlayerA, $detailPlayerB) as $flaggedLabel)
                                        <span class="rounded-lg border border-rose-500/35 bg-rose-500/10 px-2.5 py-1 text-[10px] font-bold text-rose-300">
                                            {{ __('Flagged') }}: {{ $flaggedLabel }}
                                        </span>
                                    @endforeach
                                </div>
                                @if($detailAi->summary)
                                    <p class="leading-relaxed text-slate-300">{{ $detailAi->summary }}</p>
                                @endif
                            @elseif($detailAi->isInProgress())
                                <div role="status" class="flex items-center gap-2 rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-3 py-2 text-[11px] text-cyan-200">
                                    <span class="h-3 w-3 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin shrink-0" aria-hidden="true"></span>
                                    <span>{{ __('AI review is currently running in real time. Results will appear automatically once finished.') }}</span>
                                </div>
                            @endif
                        </div>
                    @endif

                </div>
                <div x-show="detailTab === 'history'" x-cloak class="p-6 overflow-y-auto space-y-5 flex-grow text-xs">
                    {{-- Disputes section --}}
                    @if($selectedMatch->disputes->count() > 0)
                        <div>
                            <span class="text-[10px] text-red-400 font-bold uppercase tracking-wider block mb-2">
                                Disputes Logged ({{ $selectedMatch->disputes->count() }})
                            </span>
                            <div class="space-y-4">
                                @foreach($selectedMatch->disputes as $disp)
                                    <div class="bg-red-500/5 border border-red-500/15 rounded-xl p-4 space-y-3"
                                         wire:key="disp-{{ $disp->id }}">

                                        {{-- Header: filed by + status badge --}}
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">Filed By</span>
                                                <span class="text-slate-200 font-semibold text-sm">{{ $disp->openedBy->username }}</span>
                                                @if($disp->created_at)
                                                    <span class="text-slate-600 text-[10px] block">{{ $disp->created_at->copy()->setTimezone(app(\App\Modules\Tournament\Services\TournamentTimezone::class)->value())->format('M d, Y · H:i T') }}</span>
                                                @endif
                                            </div>
                                            <span class="inline-block shrink-0 px-2.5 py-1 rounded-lg border font-bold uppercase text-[9px] tracking-wider
                                                  {{ match($disp->status->value) {
                                                      'resolved'     => 'bg-indigo-500/10 text-indigo-400 border-indigo-500/20',
                                                      'under_review' => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                                                      default        => 'bg-red-500/10 text-red-400 border-red-500/20',
                                                  } }}">
                                                {{ str_replace('_', ' ', $disp->status->value) }}
                                            </span>
                                        </div>

                                        {{-- Player's note --}}
                                        @if($disp->reason)
                                            <div class="bg-slate-900/70 border border-slate-800 rounded-lg px-3 py-2.5">
                                                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block mb-1">{{ $disp->reason === 'V2 result submissions conflict.' ? 'Result Conflict' : "Player's Note" }}</span>
                                                <p class="text-slate-300 leading-relaxed">{{ $disp->reason }}</p>
                                            </div>
                                        @endif

                                        {{-- Evidence thumbnails --}}
                                        @if($disp->evidence->count() > 0)
                                            <div class="border-t border-slate-800/60 pt-3">
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-2">
                                                    Player responses and evidence ({{ $disp->evidence->count() }})
                                                </span>
                                                <div class="grid grid-cols-2 gap-2">
                                                    @foreach($disp->evidence as $ev)
                                                        <div class="rounded-lg border border-slate-800 bg-slate-950 p-2">
                                                            @if($ev->file_path)
                                                                <a href="{{ route('match.evidence.show', $ev->uuid) }}" target="_blank" class="group relative block overflow-hidden rounded-md">
                                                                    <img src="{{ route('match.evidence.show', $ev->uuid) }}" alt="Evidence from {{ $ev->uploadedBy?->username ?? 'player' }}" class="h-28 w-full object-cover opacity-80 transition-opacity group-hover:opacity-100">
                                                                </a>
                                                            @else
                                                                <p class="rounded-md border border-slate-800 bg-slate-900 px-3 py-5 text-center text-[10px] text-slate-500">No screenshot attached</p>
                                                            @endif
                                                            <div class="mt-2 flex items-center justify-between gap-2">
                                                                <p class="text-[10px] font-semibold text-slate-300 truncate">{{ $ev->uploadedBy?->username ?? 'Player' }}</p>
                                                                <span class="shrink-0 rounded border px-1.5 py-0.5 text-[9px] font-bold uppercase {{ (int) ($ev->attempt_number ?? 1) > 1 ? 'border-amber-500/35 bg-amber-500/15 text-amber-300' : 'border-slate-700 bg-slate-900 text-slate-400' }}">
                                                                    {{ (int) ($ev->attempt_number ?? 1) > 1 ? __('Attempt #:num (Resubmission)', ['num' => $ev->attempt_number]) : __('Attempt #1') }}
                                                                </span>
                                                            </div>
                                                            @if($ev->reason)
                                                                <p class="mt-1 whitespace-pre-wrap break-words text-xs leading-relaxed text-slate-400">{{ $ev->reason }}</p>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @else
                                            <p class="text-[10px] text-slate-600 italic border-t border-slate-800/60 pt-2">No evidence screenshots uploaded yet.</p>
                                        @endif

                                        {{-- AI review audit summary in Dispute History --}}
                                        @if($disp->latestAiAnalysis)
                                            @php
                                                $histAi = $disp->latestAiAnalysis;
                                                $histPlayerA = $selectedMatch->playerARegistration?->user?->username;
                                                $histPlayerB = $selectedMatch->playerBRegistration?->user?->username;
                                            @endphp
                                            <div class="rounded-lg border border-indigo-500/25 bg-indigo-950/20 p-3 space-y-2">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-indigo-300">
                                                        <i data-lucide="sparkles" class="h-3.5 w-3.5"></i>
                                                        {{ __('Reviewed by AI') }} · {{ $histAi->shortEscalationLabel() }}
                                                    </span>
                                                    <span class="text-[10px] text-slate-400">{{ $histAi->provider }} · {{ $histAi->model }} · v{{ $histAi->analysis_version }}</span>
                                                </div>
                                                @if($histAi->escalationReasonSummary())
                                                    <p class="rounded border border-amber-500/25 bg-amber-500/10 px-2.5 py-1.5 text-[11px] text-amber-200">
                                                        <span class="font-bold">{{ __('Why Escalated') }}:</span> {{ $histAi->escalationReasonSummary() }}
                                                    </p>
                                                @endif
                                                @if($histAi->status === 'completed')
                                                    <div class="flex flex-wrap items-center gap-2 text-[10px]">
                                                        <span class="rounded border border-slate-700 bg-slate-900/70 px-2 py-0.5 font-bold text-slate-200">{{ __('AI Result') }}: {{ $histAi->suggestedOutcomeLabel($histPlayerA, $histPlayerB) }}</span>
                                                        <span class="rounded border border-cyan-500/30 bg-cyan-500/10 px-2 py-0.5 font-mono font-bold text-cyan-300">{{ number_format((float) $histAi->confidence * 100, 1) }}% {{ __('Confidence') }}</span>
                                                    </div>
                                                    @if($histAi->summary)
                                                        <p class="text-[11px] leading-relaxed text-slate-300">{{ $histAi->summary }}</p>
                                                    @endif
                                                @endif
                                            </div>
                                        @endif

                                        {{-- Resolved info --}}
                                        @if($disp->status->value === 'resolved')
                                            <div class="grid grid-cols-2 gap-2 border-t border-slate-800/60 pt-3 text-xs">
                                                <div>
                                                    <span class="text-slate-500 block">Resolution</span>
                                                    <span class="text-slate-300 font-bold block uppercase mt-0.5">{{ str_replace('_', ' ', $disp->resolution->value) }}</span>
                                                </div>
                                                <div>
                                                    <span class="text-slate-500 block">Resolved By</span>
                                                    <span class="text-slate-300 block mt-0.5">{{ $disp->resolved_by !== null ? 'Admin #'.$disp->resolved_by : __('AI Auto-Resolved') }} · {{ $disp->resolved_at?->copy()->setTimezone(app(\App\Modules\Tournament\Services\TournamentTimezone::class)->value())->format('M d, H:i T') }}</span>
                                                </div>
                                            </div>
                                        @endif

                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <p class="text-slate-500">{{ __('No disputes have been recorded for this match.') }}</p>
                    @endif

                </div>

                {{-- Footer --}}
                <div class="px-6 py-4 border-t border-slate-800 bg-[#0b0f19] flex justify-end gap-3 shrink-0">
                    @if($activeDispute)
                        <button type="button" @click="openDispute({{ $activeDispute->id }})" class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2.5 text-xs font-bold uppercase text-white hover:bg-red-500">
                            <i data-lucide="gavel" class="h-4 w-4"></i>{{ __('Resolve Dispute') }}
                        </button>
                    @elseif(!in_array($selectedMatch->status->value, ['completed','forfeited']) && $selectedMatch->player_a_registration_id && $selectedMatch->player_b_registration_id)
                        <button wire:click="openOverrideModal({{ $selectedMatch->id }})"
                                class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                            <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                            {{ __('Set Match Result') }}
                        </button>
                    @endif
                    <button wire:click="closeDetailModal"
                            class="bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ─── Override Result Modal ────────────────────────────────────────────── --}}
    @if($showOverrideModal && $this->selectedMatch)
        @php $selectedMatch = $this->selectedMatch; @endphp
        <div class="fixed inset-0 z-[60] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/75 backdrop-blur-sm" wire:click="$set('showOverrideModal', false)"></div>
            <div class="bg-[#0f172a] border border-slate-800 rounded-xl max-w-md w-full overflow-hidden shadow-2xl relative z-10"
                 wire:key="override-modal-{{ $selectedMatch->id }}">
                <div class="px-6 py-4 border-b border-slate-800 bg-[#0b0f19] flex justify-between items-center">
                    <h3 class="text-sm font-bold text-slate-200 uppercase tracking-wider">{{ __('Set Match Result') }}</h3>
                    <button wire:click="$set('showOverrideModal', false)" class="text-slate-400 hover:text-white">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form wire:submit.prevent="overrideResult" class="p-6 space-y-4">
                    <div class="bg-indigo-500/5 border border-indigo-500/10 text-indigo-300 p-3 rounded-lg text-xs leading-relaxed">
                        <i data-lucide="info" class="w-4 h-4 inline mr-1 text-indigo-400 align-text-bottom"></i>
                        This will force-advance the selected winner in the tournament bracket.
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-400 uppercase mb-2">Select the winner</label>
                        <div class="space-y-2">
                            <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                <input type="radio" wire:model="winnerRegistrationId" value="{{ $selectedMatch->player_a_registration_id }}" class="text-emerald-600 focus:ring-emerald-500 mr-3">
                                <div class="text-xs">
                                    <span class="font-bold text-slate-100 block">Player A</span>
                                    <span class="text-slate-400">{{ $selectedMatch->playerARegistration?->user->username }}</span>
                                </div>
                            </label>
                            <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                <input type="radio" wire:model="winnerRegistrationId" value="{{ $selectedMatch->player_b_registration_id }}" class="text-emerald-600 focus:ring-emerald-500 mr-3">
                                <div class="text-xs">
                                    <span class="font-bold text-slate-100 block">Player B</span>
                                    <span class="text-slate-400">{{ $selectedMatch->playerBRegistration?->user->username }}</span>
                                </div>
                            </label>
                        </div>
                        @error('winnerRegistrationId') <span class="text-red-400 text-xs mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-800 flex justify-end gap-3">
                        <button type="button" wire:click="$set('showOverrideModal', false)"
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                            Cancel
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled" wire:target="overrideResult"
                                class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                            <span wire:loading.remove wire:target="overrideResult">Save Winner</span>
                            <span wire:loading wire:target="overrideResult">Saving…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ─── Dispute Resolution Modal ─────────────────────────────────────────── --}}
    @php
        $preparedDisputes = $this->selectedMatch?->disputes->whereIn('status', [\App\Shared\Enums\DisputeStatus::OPEN, \App\Shared\Enums\DisputeStatus::UNDER_REVIEW]) ?? collect();
        if ($this->selectedDispute && ! $preparedDisputes->contains('id', $this->selectedDispute->id)) {
            $preparedDisputes = $preparedDisputes->push($this->selectedDispute);
        }
    @endphp
    @foreach($preparedDisputes as $resolveDispute)
        <div wire:key="prepared-dispute-{{ $resolveDispute->id }}" x-show="disputeOpen && disputeId === {{ $resolveDispute->id }}" x-cloak @keydown.escape.window="disputeOpen = false" class="fixed inset-0 z-[60] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/75 backdrop-blur-sm" @click="disputeOpen = false"></div>
            <div class="bg-[#0f172a] border border-slate-800 rounded-xl max-w-2xl w-full overflow-hidden shadow-2xl relative z-10 max-h-[90vh] flex flex-col"
                 wire:key="dispute-modal-{{ $resolveDispute->id }}">

                <div class="px-6 py-4 border-b border-slate-800 bg-[#0b0f19] flex justify-between items-center shrink-0">
                    <div>
                        <h3 class="text-sm font-bold text-red-400 uppercase tracking-wider">Resolve Match Dispute</h3>
                        <p class="text-[10px] text-slate-500 mt-0.5">Review the player's note and evidence before ruling.</p>
                    </div>
                    <button @click="disputeOpen = false" class="text-slate-400 hover:text-white transition-colors">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <div class="overflow-y-auto flex-grow">
                    <form x-data="{ submitting: false, requestError: '' }"
                          @submit.prevent="if (submitting) return; submitting = true; requestError = ''; try { await $wire.resolveDispute(); } catch (error) { requestError = @js(__('The request could not be completed. Check your connection and try again.')); } finally { submitting = false; }"
                          class="p-6 space-y-5">

                        {{-- Filed by + status --}}
                        <div class="flex items-center justify-between text-xs">
                            <div>
                                <span class="text-slate-500 block">Dispute filed by</span>
                                <span class="text-slate-200 font-bold text-sm">{{ $resolveDispute->openedBy->username }}</span>
                            </div>
                            <span class="inline-block px-2.5 py-1 rounded-lg border font-bold uppercase text-[9px] tracking-wider
                                  {{ match($resolveDispute->status->value) {
                                      'under_review' => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                                      default        => 'bg-red-500/10 text-red-400 border-red-500/20',
                                  } }}">
                                {{ str_replace('_', ' ', $resolveDispute->status->value) }}
                            </span>
                        </div>

                        {{-- Player's note --}}
                        @if($resolveDispute->reason)
                            <div class="bg-slate-900/70 border border-slate-800 rounded-lg px-4 py-3">
                                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block mb-1.5">
                                    <i data-lucide="message-square" class="w-3 h-3 inline mr-1 align-text-bottom"></i>
                                    {{ $resolveDispute->reason === 'V2 result submissions conflict.' ? 'Result Conflict' : "Player's Note" }}
                                </span>
                                <p class="text-slate-300 text-xs leading-relaxed">{{ $resolveDispute->reason }}</p>
                            </div>
                        @endif

                        {{-- AI Dispute Assistant Panel (shown first so admin immediately sees AI triage + escalation reason) --}}
                        @php
                            $aiAnalysis = $resolveDispute->latestAiAnalysis;
                            $aiInProgress = (bool) $aiAnalysis?->isInProgress();
                            $resolvePlayerA = $resolveDispute->match->playerARegistration?->user?->username;
                            $resolvePlayerB = $resolveDispute->match->playerBRegistration?->user?->username;
                            $resolveFlaggedLabels = $aiAnalysis?->flaggedSideLabels($resolvePlayerA, $resolvePlayerB) ?? [];
                        @endphp
                        <div class="rounded-xl border border-indigo-500/25 bg-indigo-950/20 p-4 space-y-3 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if($aiInProgress)
                                        <span class="h-3.5 w-3.5 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin shrink-0" aria-hidden="true"></span>
                                    @else
                                        <i data-lucide="sparkles" class="h-4 w-4 text-indigo-400"></i>
                                    @endif
                                    <span class="font-bold uppercase tracking-wider text-indigo-300">{{ __('AI Dispute Assistant') }}</span>
                                    @if($aiAnalysis)
                                        @php
                                            $aiStatusClass = match (true) {
                                                $aiInProgress => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35 animate-pulse',
                                                $aiAnalysis->status === 'completed' && $aiAnalysis->auto_resolved_at !== null => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                                                $aiAnalysis->auto_resolve_blocked_reason === 'awaiting_player_resubmission' => 'bg-rose-500/15 text-rose-300 border-rose-500/35',
                                                $aiAnalysis->auto_resolve_blocked_reason === 'resubmission_failed_admin_review' => 'bg-red-500/15 text-red-300 border-red-500/35',
                                                $aiAnalysis->status === 'completed' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                                                default => 'bg-red-500/15 text-red-300 border-red-500/30',
                                            };
                                            $aiStatusLabel = match (true) {
                                                $aiInProgress => __('AI Reviewing…'),
                                                $aiAnalysis->status === 'completed' && $aiAnalysis->auto_resolved_at !== null => __('AI Auto-Resolved'),
                                                $aiAnalysis->auto_resolve_blocked_reason === 'awaiting_player_resubmission' => __('AI Flagged · Awaiting Player Resubmission'),
                                                $aiAnalysis->auto_resolve_blocked_reason === 'resubmission_failed_admin_review' => __('AI Flagged 2/2 · Escalated to Admin'),
                                                $aiAnalysis->status === 'completed' => __('Reviewed by AI · Escalated to Admin'),
                                                default => __('AI Review Failed · Escalated'),
                                            };
                                        @endphp
                                        <span class="inline-flex rounded border px-2 py-0.5 text-[9px] font-bold uppercase {{ $aiStatusClass }}">{{ $aiStatusLabel }}</span>
                                    @endif
                                </div>
                                @if(Auth::user()?->hasAnyRole(['ADMIN', 'SUPER_ADMIN']))
                                    <button
                                        type="button"
                                        wire:click="rerunAiAnalysis({{ $resolveDispute->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="rerunAiAnalysis({{ $resolveDispute->id }})"
                                        @disabled($aiInProgress)
                                        class="rounded-lg border border-indigo-500/40 bg-indigo-500/15 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-indigo-200 transition hover:bg-indigo-500/25 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {{ $aiInProgress ? __('AI Reviewing…') : __('Re-run AI Analysis') }}
                                    </button>
                                @endif
                            </div>

                            @if($aiAutoTriggerDisabled ?? false)
                                <div class="rounded-lg border border-amber-500/35 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-200">
                                    {{ __('Automatic AI dispute review is currently OFF in System Settings. Enable it in') }}
                                    <a href="{{ route('admin.system-settings') }}" wire:navigate class="font-bold underline hover:text-white">{{ __('System Settings → AI Dispute Assistant') }}</a>
                                    {{ __('so disputes trigger AI automatically.') }}
                                </div>
                            @endif

                                @if($aiAnalysis && $aiAnalysis->escalationReasonSummary())
                                <div class="rounded-lg border border-amber-500/35 bg-amber-500/10 px-3 py-2.5 text-[11px] text-amber-100">
                                    <p class="font-bold uppercase tracking-wider text-amber-300">{{ $aiAnalysis->auto_resolve_blocked_reason === 'awaiting_player_resubmission' ? __('Resubmission Requested') : __('Why Escalated to Admin') }}</p>
                                    <p class="mt-0.5 leading-relaxed">{{ $aiAnalysis->escalationReasonSummary() }}</p>
                                    @if($aiAnalysis->hasPendingResubmission() && $aiAnalysis->resubmission_deadline_at?->isFuture())
                                        <div wire:key="admin-resubmit-clock-{{ $resolveDispute->id }}-{{ $aiAnalysis->resubmission_deadline_at->getTimestampMs() }}"
                                             x-data="{ ...matchResultTimer(@js($aiAnalysis->resubmission_deadline_at->getTimestampMs()), @js(now()->getTimestampMs())), refreshed: false }"
                                             x-effect="if (expired && !refreshed) { refreshed = true; setTimeout(() => $wire.$refresh(), 800); }"
                                             class="mt-2 inline-flex items-center gap-2 rounded border border-amber-400/40 bg-slate-950/60 px-2.5 py-1 text-[10px] font-bold text-amber-200">
                                            <span>{{ __('Resubmission timer') }}:</span>
                                            <span class="font-mono text-amber-300" x-text="expired ? '0m 0s' : formatTime(timeLeft)"></span>
                                        </div>
                                    @endif
                                    @if($aiAnalysis->auto_resolve_blocked_reason)
                                        <p class="mt-1 font-mono text-[10px] text-amber-300/75">{{ __('Guardrail code') }}: {{ $aiAnalysis->auto_resolve_blocked_reason }}</p>
                                    @endif
                                </div>
                            @endif

                            @if($aiAnalysis && $aiAnalysis->status === 'completed')
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-lg border border-slate-700 bg-slate-900/70 px-2.5 py-1 text-[10px] font-bold text-slate-200">
                                        {{ __('AI Result') }}: {{ $aiAnalysis->suggestedOutcomeLabel($resolvePlayerA, $resolvePlayerB) }}
                                    </span>
                                    <span class="rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-2.5 py-1 font-mono text-[10px] font-bold text-cyan-300">
                                        {{ number_format((float) $aiAnalysis->confidence * 100, 1) }}% {{ __('Confidence') }}
                                    </span>
                                    <span class="text-[10px] text-slate-400">{{ $aiAnalysis->provider }} · {{ $aiAnalysis->model }} · v{{ $aiAnalysis->analysis_version }}</span>
                                </div>

                                @if($resolveFlaggedLabels !== [])
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-rose-300">{{ __('Flagged Player(s)') }}:</span>
                                        @foreach($resolveFlaggedLabels as $flaggedLabel)
                                            <span class="rounded border border-rose-500/35 bg-rose-500/15 px-2 py-0.5 text-[10px] font-bold text-rose-200">{{ $flaggedLabel }}</span>
                                        @endforeach
                                    </div>
                                @endif

                                @if($aiAnalysis->summary)
                                    <p class="leading-relaxed text-slate-300">{{ $aiAnalysis->summary }}</p>
                                @endif

                                @if(! empty($aiAnalysis->evidence_findings_json))
                                    <div>
                                        <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('AI Evidence Findings') }}</span>
                                        <ul class="list-disc space-y-1 pl-4 text-[11px] text-slate-300">
                                            @foreach($aiAnalysis->evidence_findings_json as $finding)
                                                <li>{{ $finding }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if(! empty($aiAnalysis->red_flags_json))
                                    <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200">
                                        <span class="font-bold uppercase tracking-wider text-red-300">{{ __('Red Flags') }}:</span>
                                        {{ implode(', ', $aiAnalysis->red_flags_json) }}
                                    </div>
                                @endif

                                @if(! empty($aiAnalysis->player_feedback_json))
                                    <div class="rounded-lg border border-slate-700 bg-slate-900/70 px-3 py-2 text-[11px] text-slate-300 space-y-1">
                                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Feedback Shown to Flagged Player(s)') }}</span>
                                        @foreach($aiAnalysis->player_feedback_json as $sideKey => $feedbackText)
                                            <p><strong class="text-slate-200">{{ $sideKey === 'player_a' ? ($resolvePlayerA ?? 'Player A') : ($resolvePlayerB ?? 'Player B') }}:</strong> {{ $feedbackText }}</p>
                                        @endforeach
                                    </div>
                                @endif
                            @elseif($aiAnalysis && $aiAnalysis->status === 'failed')
                                <p class="text-[11px] text-red-300">{{ __('Proceed with manual evidence review below.') }}</p>
                            @elseif($aiInProgress)
                                <div role="status" class="flex items-center gap-2 rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-3 py-2.5 text-[11px] text-cyan-200">
                                    <span class="h-3.5 w-3.5 rounded-full border-2 border-cyan-300/35 border-t-cyan-300 animate-spin shrink-0" aria-hidden="true"></span>
                                    <span>{{ __('AI analysis is running in real time. This modal updates automatically once complete — you may still resolve manually at any time.') }}</span>
                                </div>
                            @else
                                <p class="text-[11px] text-slate-400">{{ __('No AI analysis has been run for this dispute yet.') }}</p>
                            @endif
                        </div>

                        {{-- Evidence --}}
                        @if($resolveDispute->evidence->count() > 0)
                            <div>
                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-2">
                                    <i data-lucide="image" class="w-3 h-3 inline mr-1 align-text-bottom"></i>
                                    Player responses and evidence ({{ $resolveDispute->evidence->count() }})
                                </span>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach($resolveDispute->evidence as $ev)
                                        <div class="min-w-0">
                                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                                <span class="text-[10px] font-semibold text-slate-300 truncate">{{ $ev->uploadedBy?->username ?? 'Player' }}</span>
                                                <span class="shrink-0 rounded border px-1.5 py-0.5 text-[9px] font-bold uppercase {{ (int) ($ev->attempt_number ?? 1) > 1 ? 'border-amber-500/35 bg-amber-500/15 text-amber-300' : 'border-slate-700 bg-slate-900 text-slate-400' }}">
                                                    {{ (int) ($ev->attempt_number ?? 1) > 1 ? __('Attempt #:num (Resubmission)', ['num' => $ev->attempt_number]) : __('Attempt #1') }}
                                                </span>
                                            </div>
                                        @if($ev->file_path)
                                        <a href="{{ route('match.evidence.show', $ev->uuid) }}" target="_blank"
                                           class="group relative block rounded-xl overflow-hidden border border-slate-800 bg-slate-950 hover:border-indigo-500/60 transition-all">
                                            <img src="{{ route('match.evidence.show', $ev->uuid) }}"
                                                 alt="Evidence screenshot"
                                                 class="w-full h-36 object-cover opacity-80 group-hover:opacity-100 group-hover:scale-105 transition-all duration-300"
                                                 onerror="this.closest('a').innerHTML='<div class=\'flex flex-col items-center justify-center h-36 text-slate-600 gap-2\'><svg xmlns=\'http://www.w3.org/2000/svg\' class=\'w-8 h-8\' fill=\'none\' viewBox=\'0 0 24 24\' stroke=\'currentColor\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z\'/></svg><span class=\'text-[10px]\'>No preview</span></div>'">
                                            <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/10 to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-end justify-between p-2.5">
                                                <span class="text-[10px] text-white font-semibold truncate">by {{ $ev->uploadedBy->username }}</span>
                                                <i data-lucide="zoom-in" class="w-4 h-4 text-white shrink-0"></i>
                                            </div>
                                        </a>
                                        @else
                                            <p class="rounded-xl border border-slate-800 bg-slate-950 px-3 py-5 text-center text-xs text-slate-500">No screenshot attached</p>
                                        @endif
                                        @if($ev->reason)
                                            <p class="mt-2 whitespace-pre-wrap break-words text-xs leading-relaxed text-slate-300"><span class="font-bold">{{ $ev->uploadedBy?->username ?? 'Player' }}:</span> {{ $ev->reason }}</p>
                                        @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="bg-slate-900/40 border border-slate-800/60 rounded-lg p-3 text-center">
                                <i data-lucide="image-off" class="w-5 h-5 mx-auto text-slate-600 mb-1"></i>
                                <p class="text-[10px] text-slate-600">No evidence screenshots uploaded yet.</p>
                            </div>
                        @endif

                        <div class="border-t border-slate-800"></div>

                        {{-- Admin ruling --}}
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-3">
                                <i data-lucide="gavel" class="w-3.5 h-3.5 inline mr-1 align-text-bottom text-red-400"></i>
                                Admin Ruling
                            </label>
                            <div class="space-y-2">
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                    <input type="radio" wire:model="resolution" value="player_a" class="text-emerald-600 focus:ring-emerald-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Award Win to Player A</span>
                                        <span class="text-slate-400">{{ $resolveDispute->match->playerARegistration?->user->username }}</span>
                                    </div>
                                </label>
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                    <input type="radio" wire:model="resolution" value="player_b" class="text-emerald-600 focus:ring-emerald-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Award Win to Player B</span>
                                        <span class="text-slate-400">{{ $resolveDispute->match->playerBRegistration?->user->username }}</span>
                                    </div>
                                </label>
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-amber-600/50 hover:bg-amber-900/10 transition-all has-[:checked]:border-amber-500/50 has-[:checked]:bg-amber-900/10">
                                    <input type="radio" wire:model="resolution" value="{{ (int) $resolveDispute->match->tournament->workflow_version === 2 ? 'draw' : 'rematch' }}" class="text-amber-600 focus:ring-amber-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Resolve as Draw / Rematch</span>
                                        <span class="text-slate-400">{{ (int) $resolveDispute->match->tournament->workflow_version === 2 ? 'Reopens this match with a new auditable attempt' : 'Creates a fresh match slot between these two players' }}</span>
                                    </div>
                                </label>
                            </div>
                            @error('resolution') <span class="text-red-400 text-xs mt-2 block">{{ $message }}</span> @enderror
                        </div>

                        @if(Auth::user()?->hasAnyRole(['ADMIN', 'SUPER_ADMIN']))
                            <div class="rounded-xl border border-red-900/50 bg-red-950/20 p-4 space-y-3">
                                <div>
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-red-300">{{ (int) $resolveDispute->match->tournament->workflow_version === 2 ? 'Dishonest-result strike' : 'Optional compliance ban' }}</h4>
                                    <p class="mt-1 text-[10px] leading-relaxed text-red-300/70">{{ (int) $resolveDispute->match->tournament->workflow_version === 2 ? __('Use only for a confirmed deliberate false result. The third confirmed strike schedules a permanent ban after the player is eliminated or the competition ends.') : 'Use only when the reviewed proof establishes that a player deliberately submitted false evidence.' }}</p>
                                    @if((int) $resolveDispute->match->tournament->workflow_version === 2)
                                        @foreach(collect([$resolveDispute->match->playerARegistration?->user, $resolveDispute->match->playerBRegistration?->user])->filter() as $strikePlayer)
                                            <p class="mt-2 text-xs text-red-200">{{ __(':player has :count confirmed false-result strikes.', ['player' => $strikePlayer->username, 'count' => $strikePlayer->dispute_strikes_count]) }}</p>
                                            @if($strikePlayer->dispute_strikes_count >= 2)
                                                <p role="alert" class="mt-1 text-sm font-bold text-amber-300">{{ __('Another confirmed strike for :player will schedule a permanent ban after elimination or competition completion.', ['player' => $strikePlayer->username]) }}</p>
                                            @endif
                                        @endforeach
                                    @endif
                                </div>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div class="sm:col-span-2">
                                        <label class="mb-1.5 block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ (int) $resolveDispute->match->tournament->workflow_version === 2 ? 'Player receiving strike' : 'Player to ban' }}</label>
                                        <select wire:model="complianceUserId" class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs text-slate-200">
                                            <option value="">No penalty / strike</option>
                                            @if($resolveDispute->match->playerARegistration?->user)
                                                <option value="{{ $resolveDispute->match->playerARegistration->user->id }}">Player A — {{ $resolveDispute->match->playerARegistration->user->username }}</option>
                                            @endif
                                            @if($resolveDispute->match->playerBRegistration?->user)
                                                <option value="{{ $resolveDispute->match->playerBRegistration->user->id }}">Player B — {{ $resolveDispute->match->playerBRegistration->user->username }}</option>
                                            @endif
                                        </select>
                                        @error('complianceUserId') <span class="mt-1 block text-xs text-red-400">{{ $message }}</span> @enderror
                                    </div>
                                    <div @if((int) $resolveDispute->match->tournament->workflow_version === 2) class="hidden" @endif>
                                        <label class="mb-1.5 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Ban duration (days)</label>
                                        <input wire:model="complianceBanDays" type="number" min="1" max="3650" class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs text-slate-200">
                                        @error('complianceBanDays') <span class="mt-1 block text-xs text-red-400">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                                @if((int) $resolveDispute->match->tournament->workflow_version === 2)
                                    <div>
                                        <label class="mb-1.5 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Balance deduction (optional)</label>
                                        <input wire:model="balancePenalty" inputmode="decimal" class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs text-slate-200" placeholder="0.00">
                                        @error('balancePenalty') <span class="mt-1 block text-xs text-red-400">{{ $message }}</span> @enderror
                                        <p class="mt-1 text-[10px] leading-relaxed text-slate-500">{{ __('A penalty can make the wallet balance negative. Future deposits pay the amount owed first. Use 0.00 for a strike without a deduction.') }}</p>
                                    </div>
                                @endif
                                <div>
                                    <label class="mb-1.5 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Reason and evidence finding</label>
                                    <textarea wire:model="complianceBanReason" rows="2" placeholder="Explain what was proven false and which evidence supports the finding..." class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs text-slate-200 placeholder-slate-600"></textarea>
                                    @error('complianceBanReason') <span class="mt-1 block text-xs text-red-400">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        @endif

                        @if($errors->any())
                            <div role="alert" class="rounded-lg border border-red-500/50 bg-red-950/40 p-3 text-xs text-red-200">
                                <p class="font-bold">{{ __('The ruling was not saved. Please review the following:') }}</p>
                                <ul class="mt-2 list-disc space-y-1 pl-4">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <p x-show="requestError" x-text="requestError" role="alert" class="rounded-lg border border-red-500/50 bg-red-950/40 p-3 text-xs text-red-200"></p>
                        <p x-show="submitting" x-cloak role="status" aria-live="polite" class="text-xs font-semibold text-amber-300">{{ __('Saving the ruling and any penalty. Please wait…') }}</p>

                        <div class="pt-2 border-t border-slate-800 flex justify-end gap-3">
                            <button type="button" @click="disputeOpen = false"
                                    class="bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                                Cancel
                            </button>
                            <button type="submit"
                                    :disabled="submitting"
                                    class="inline-flex items-center gap-2 bg-red-600 hover:bg-red-500 disabled:opacity-50 text-white font-bold text-xs uppercase px-5 py-2.5 rounded-lg transition-colors">
                                <i data-lucide="gavel" class="w-3.5 h-3.5"></i>
                                <span x-show="!submitting">Submit Ruling</span>
                                <span x-show="submitting" x-cloak>Submitting…</span>
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    @endforeach

    {{-- ─── H2H Dispute Resolution Modal ────────────────────────────────────── --}}
    @if($showH2HDisputeModal && $this->selectedH2HMatch)
        @php $h2hMatch = $this->selectedH2HMatch; @endphp
        <div class="fixed inset-0 z-[60] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/75 backdrop-blur-sm" wire:click="closeH2HDisputeModal"></div>
            <div class="bg-[#0f172a] border border-slate-800 rounded-xl max-w-2xl w-full overflow-hidden shadow-2xl relative z-10 max-h-[90vh] flex flex-col"
                 wire:key="h2h-dispute-modal-{{ $h2hMatch->id }}">

                <div class="px-6 py-4 border-b border-slate-800 bg-[#0b0f19] flex justify-between items-center shrink-0">
                    <div>
                        <h3 class="text-sm font-bold text-red-400 uppercase tracking-wider">Resolve H2H Dispute</h3>
                        <p class="text-[10px] text-slate-500 mt-0.5">{{ $h2hMatch->uuid }}</p>
                    </div>
                    <button wire:click="closeH2HDisputeModal" class="text-slate-400 hover:text-white transition-colors">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <div class="overflow-y-auto flex-grow">
                    <form wire:submit.prevent="resolveH2HDispute" class="p-6 space-y-5">
                        <div class="grid grid-cols-3 items-center bg-[#0b0f19] border border-slate-800 rounded-xl p-4 text-center">
                            <div>
                                <span class="text-[9px] text-slate-500 font-bold block uppercase tracking-wider">Creator</span>
                                <p class="text-sm font-bold text-slate-200 mt-1">{{ $h2hMatch->creator?->username }}</p>
                                <p class="text-[10px] text-slate-500 mt-1">{{ $h2hMatch->creator_game_handle }}</p>
                            </div>
                            <div class="flex flex-col items-center gap-2">
                                <span class="text-xs font-black text-slate-700 font-mono">VS</span>
                                <span class="inline-block px-2 py-0.5 rounded border text-[9px] font-bold uppercase bg-red-500/10 text-red-400 border-red-500/20">
                                    disputed
                                </span>
                                <span class="text-[10px] text-emerald-400 font-bold">@currencySymbol{{ number_format((float) $h2hMatch->stake_amount, 2) }} each</span>
                            </div>
                            <div>
                                <span class="text-[9px] text-slate-500 font-bold block uppercase tracking-wider">Opponent</span>
                                <p class="text-sm font-bold text-slate-200 mt-1">{{ $h2hMatch->opponent?->username }}</p>
                                <p class="text-[10px] text-slate-500 mt-1">{{ $h2hMatch->opponent_game_handle }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="bg-slate-900/70 border border-slate-800 rounded-lg px-4 py-3">
                                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block mb-1.5">Submitted Result</span>
                                <p class="text-slate-300 text-xs">
                                    Winner: <strong class="text-slate-100">{{ $h2hMatch->winner?->username ?? '—' }}</strong>
                                </p>
                                <p class="text-slate-500 text-[10px] mt-1">Submitted by {{ $h2hMatch->resultSubmitter?->username ?? '—' }}</p>
                                @if($h2hMatch->result_notes)
                                    <p class="text-slate-300 text-xs leading-relaxed mt-3">{{ $h2hMatch->result_notes }}</p>
                                @endif
                                @if($h2hMatch->result_proof_path)
                                    <a href="/storage/{{ $h2hMatch->result_proof_path }}" target="_blank" class="inline-flex items-center gap-1.5 text-cyan-300 hover:text-cyan-200 text-[10px] font-bold mt-3">
                                        <i data-lucide="image" class="w-3.5 h-3.5"></i>
                                        View result proof
                                    </a>
                                @endif
                            </div>
                            <div class="bg-red-500/5 border border-red-500/15 rounded-lg px-4 py-3">
                                <span class="text-[10px] text-red-400 font-bold uppercase tracking-wider block mb-1.5">Dispute</span>
                                <p class="text-slate-300 text-xs">
                                    Filed by <strong class="text-slate-100">{{ $h2hMatch->disputer?->username ?? '—' }}</strong>
                                </p>
                                @if($h2hMatch->dispute_notes)
                                    <p class="text-slate-300 text-xs leading-relaxed mt-3">{{ $h2hMatch->dispute_notes }}</p>
                                @endif
                                @if($h2hMatch->dispute_proof_path)
                                    <a href="/storage/{{ $h2hMatch->dispute_proof_path }}" target="_blank" class="inline-flex items-center gap-1.5 text-cyan-300 hover:text-cyan-200 text-[10px] font-bold mt-3">
                                        <i data-lucide="image" class="w-3.5 h-3.5"></i>
                                        View dispute proof
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-3">
                                <i data-lucide="gavel" class="w-3.5 h-3.5 inline mr-1 align-text-bottom text-red-400"></i>
                                Admin Ruling
                            </label>
                            <div class="space-y-2">
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                    <input type="radio" wire:model="h2hResolution" value="player_a" class="text-emerald-600 focus:ring-emerald-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Award Win to Creator</span>
                                        <span class="text-slate-400">{{ $h2hMatch->creator?->username }}</span>
                                    </div>
                                </label>
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-emerald-600/50 hover:bg-emerald-900/10 transition-all has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-900/10">
                                    <input type="radio" wire:model="h2hResolution" value="player_b" class="text-emerald-600 focus:ring-emerald-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Award Win to Opponent</span>
                                        <span class="text-slate-400">{{ $h2hMatch->opponent?->username }}</span>
                                    </div>
                                </label>
                                <label class="flex items-center bg-slate-900 border border-slate-800 rounded-xl p-3.5 cursor-pointer hover:border-amber-600/50 hover:bg-amber-900/10 transition-all has-[:checked]:border-amber-500/50 has-[:checked]:bg-amber-900/10">
                                    <input type="radio" wire:model="h2hResolution" value="refund" class="text-amber-600 focus:ring-amber-500 mr-3 shrink-0">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-100 block">Void and Refund</span>
                                        <span class="text-slate-400">Return each player's locked stake.</span>
                                    </div>
                                </label>
                            </div>
                            @error('h2hResolution') <span class="text-red-400 text-xs mt-2 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="pt-2 border-t border-slate-800 flex justify-end gap-3">
                            <button type="button" wire:click="closeH2HDisputeModal"
                                    class="bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs uppercase px-4 py-2.5 rounded-lg transition-colors">
                                Cancel
                            </button>
                            <button type="submit"
                                    wire:loading.attr="disabled" wire:target="resolveH2HDispute"
                                    class="inline-flex items-center gap-2 bg-red-600 hover:bg-red-500 disabled:opacity-50 text-white font-bold text-xs uppercase px-5 py-2.5 rounded-lg transition-colors">
                                <i data-lucide="gavel" class="w-3.5 h-3.5"></i>
                                <span wire:loading.remove wire:target="resolveH2HDispute">Submit Ruling</span>
                                <span wire:loading wire:target="resolveH2HDispute">Submitting…</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
