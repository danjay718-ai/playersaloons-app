<div class="player-match-room space-y-3 lg:space-y-8" x-data="matchRoomRealtime($wire, @js($match->uuid))" @if($isParticipant && $match->status->value === 'ready') wire:poll.30s.visible="refreshMatchStatus" @elseif($isParticipant && in_array($match->status->value, ['in_progress', 'waiting_for_confirmation', 'disputed'])) wire:poll.30s.visible @endif>
    <x-ui.toasts />

    @if($isDefeated)
        <div role="alert" class="flex items-start gap-3 rounded-2xl border border-rose-500/40 bg-rose-500/10 p-4 text-rose-100 shadow-lg shadow-rose-950/20">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-rose-500/15 text-rose-300">
                <i data-lucide="shield-x" class="h-5 w-5"></i>
            </span>
            <div>
                <p class="text-xs font-black uppercase tracking-wider text-rose-200">Defeated</p>
                <p class="mt-1 text-sm leading-relaxed">{{ $defeatMessage ?? 'You were defeated in this match.' }}</p>
            </div>
        </div>
    @endif

    @if(! $isAdmin)
        @php
            $compactPlayerAName = $match->playerARegistration?->team?->name
                ?: ($match->playerARegistration?->user?->profile?->display_name
                    ?: ($match->playerARegistration?->user?->username ?: __('TBD')));
            $compactPlayerBName = $match->playerBRegistration?->team?->name
                ?: ($match->playerBRegistration?->user?->profile?->display_name
                    ?: ($match->playerBRegistration?->user?->username ?: __('TBD')));
            $compactPlayerAWon = $match->winner_registration_id && $match->winner_registration_id === $match->player_a_registration_id;
            $compactPlayerBWon = $match->winner_registration_id && $match->winner_registration_id === $match->player_b_registration_id;
        @endphp

        {{-- Mobile & Tablet (< 1024px) Compact 1-Row Match Fixture (Round + Player A vs Player B) --}}
        <div data-match-content="matchup" class="rounded-xl border border-zinc-850 bg-gradient-to-b from-zinc-900 to-zinc-950 px-3 py-2.5 shadow-md lg:hidden">
            <div class="flex items-center justify-between gap-2 border-b border-zinc-800/80 pb-2">
                <div class="flex min-w-0 items-center gap-2">
                    @unless($embedded)
                        <a href="/tournaments/{{ $match->tournament->uuid }}/view" wire:navigate aria-label="{{ __('Return to Tournament') }}" class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-violet-500/30 bg-violet-500/10 text-violet-300 transition-colors hover:bg-violet-500/20">
                            <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
                        </a>
                    @endunless
                    <span class="truncate font-orbitron text-[11px] font-black uppercase tracking-wide text-zinc-200">
                        {{ __('Round :value1 • Match :value2', ['value1' => ($match->round?->round_number ?? '—'), 'value2' => ($roundMatchNumber)]) }}
                    </span>
                </div>
                <div class="shrink-0">
                    @include('livewire.match.partials._match-status-badge')
                </div>
            </div>

            <div class="mt-2.5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2">
                <div class="flex min-w-0 items-center gap-2">
                    <div class="h-8 w-8 shrink-0 overflow-hidden rounded-full border {{ $compactPlayerAWon ? 'border-emerald-400' : 'border-zinc-700' }} bg-zinc-950">
                        @if($match->playerARegistration?->user?->profile?->avatar_url)
                            <img src="{{ $match->playerARegistration->user->profile->avatar_url }}" alt="{{ $compactPlayerAName }}" class="h-full w-full object-cover">
                        @elseif($match->playerARegistration?->user)
                            <span class="flex h-full w-full items-center justify-center bg-gradient-to-br from-purple-600 to-fuchsia-600 font-orbitron text-[10px] font-black text-white">{{ strtoupper(substr($match->playerARegistration->user->username, 0, 2)) }}</span>
                        @else
                            <div class="flex h-full w-full items-center justify-center text-zinc-500"><i data-lucide="user" class="h-4 w-4"></i></div>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-bold {{ $compactPlayerAWon ? 'text-emerald-300' : 'text-white' }}" translate="no">{{ $compactPlayerAName }}</p>
                        @if($compactPlayerAWon)
                            <span class="text-[9px] font-black uppercase tracking-wider text-emerald-400">{{ __('Winner') }}</span>
                        @elseif($compactPlayerBWon)
                            <span class="text-[9px] font-bold uppercase tracking-wider text-rose-400">{{ __('Loser') }}</span>
                        @endif
                    </div>
                </div>

                <span class="px-1 font-orbitron text-xs font-black tracking-widest text-violet-400">VS</span>

                <div class="flex min-w-0 items-center justify-end gap-2 text-right">
                    <div class="min-w-0">
                        <p class="truncate text-xs font-bold {{ $compactPlayerBWon ? 'text-emerald-300' : 'text-white' }}" translate="no">{{ $compactPlayerBName }}</p>
                        @if($compactPlayerBWon)
                            <span class="text-[9px] font-black uppercase tracking-wider text-emerald-400">{{ __('Winner') }}</span>
                        @elseif($compactPlayerAWon)
                            <span class="text-[9px] font-bold uppercase tracking-wider text-rose-400">{{ __('Loser') }}</span>
                        @endif
                    </div>
                    <div class="h-8 w-8 shrink-0 overflow-hidden rounded-full border {{ $compactPlayerBWon ? 'border-emerald-400' : 'border-zinc-700' }} bg-zinc-950">
                        @if($match->playerBRegistration?->user?->profile?->avatar_url)
                            <img src="{{ $match->playerBRegistration->user->profile->avatar_url }}" alt="{{ $compactPlayerBName }}" class="h-full w-full object-cover">
                        @elseif($match->playerBRegistration?->user)
                            <span class="flex h-full w-full items-center justify-center bg-gradient-to-br from-blue-600 to-indigo-600 font-orbitron text-[10px] font-black text-white">{{ strtoupper(substr($match->playerBRegistration->user->username, 0, 2)) }}</span>
                        @else
                            <div class="flex h-full w-full items-center justify-center text-zinc-500"><i data-lucide="user" class="h-4 w-4"></i></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Mobile & Tablet (< 1024px) Compact 1-Row Side A / Side B Game IDs right above Submit Results --}}
        @if($isParticipant)
            @php
                $compactSideA = $match->playerARegistration?->tournamentTeam?->members?->isNotEmpty()
                    ? $match->playerARegistration->tournamentTeam->members->map(fn ($m) => $m->game_id_value ?: $m->user?->username)->filter()->implode(', ')
                    : ($match->playerARegistration?->game_id_value ?: ($match->playerARegistration?->user?->username ? '@'.$match->playerARegistration->user->username : __('TBD')));
                $compactSideB = $match->playerBRegistration?->tournamentTeam?->members?->isNotEmpty()
                    ? $match->playerBRegistration->tournamentTeam->members->map(fn ($m) => $m->game_id_value ?: $m->user?->username)->filter()->implode(', ')
                    : ($match->playerBRegistration?->game_id_value ?: ($match->playerBRegistration?->user?->username ? '@'.$match->playerBRegistration->user->username : __('TBD')));
            @endphp
            <div class="rounded-xl border border-cyan-900/40 bg-cyan-950/15 px-3 py-2 lg:hidden">
                <div class="grid grid-cols-2 gap-2">
                    <div class="min-w-0 rounded-lg border border-zinc-800/80 bg-zinc-950/75 px-2.5 py-1.5">
                        <span class="block text-[9px] font-black uppercase tracking-wider text-zinc-500">{{ __('Side A ID') }}</span>
                        <strong class="block truncate text-xs font-bold text-cyan-300" translate="no">{{ $compactSideA }}</strong>
                    </div>
                    <div class="min-w-0 rounded-lg border border-zinc-800/80 bg-zinc-950/75 px-2.5 py-1.5">
                        <span class="block text-[9px] font-black uppercase tracking-wider text-zinc-500">{{ __('Side B ID') }}</span>
                        <strong class="block truncate text-xs font-bold text-fuchsia-300" translate="no">{{ $compactSideB }}</strong>
                    </div>
                </div>
                @if($match->lobby_code || $match->lobby_password)
                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-zinc-800/70 pt-1.5 text-[11px] text-violet-200">
                        @if($match->lobby_code)<span><span class="font-bold text-violet-400">{{ __('Lobby') }}:</span> {{ $match->lobby_code }}</span>@endif
                        @if($match->lobby_password)<span><span class="font-bold text-violet-400">{{ __('Pass') }}:</span> {{ $match->lobby_password }}</span>@endif
                    </div>
                @endif
            </div>
        @endif
    @endif

    @if(! $embedded || $isAdmin)
    <!-- Match Header Card (Desktop view untouched; shown on all widths for Admin) -->
    <div class="{{ $isAdmin ? '' : 'hidden lg:block' }} decorated-card match-room-card bg-zinc-900 border border-zinc-850 rounded-2xl p-5 md:p-6 shadow-xl relative overflow-hidden">
        <i data-lucide="gamepad-2" aria-hidden="true" class="ui-card-watermark"></i>
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                @unless($embedded)
                    <a href="/tournaments/{{ $match->tournament->uuid }}/view" wire:navigate class="inline-flex items-center gap-1.5 rounded-lg border border-violet-500/30 bg-violet-500/10 px-3 py-2 text-xs font-bold text-violet-300 transition-colors hover:bg-violet-500/20 uppercase tracking-wider">
                        <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                        <span>Return to Tournament</span>
                    </a>
                @endunless
                <p class="mt-2 text-xs font-semibold text-zinc-400">{{ $match->tournament->name }}</p>
                <h1 class="text-2xl md:text-3xl font-black font-orbitron tracking-wider text-white mt-1.5 uppercase">
                    {{ $embedded ? 'SUBMIT RESULT' : 'MATCH ROOM' }}
                </h1>
                <p class="text-xs text-zinc-500 mt-0.5">{{ __('Round :value1 • Match :value2', ['value1' => ($match->round?->round_number ?? '—'), 'value2' => ($roundMatchNumber)]) }}</p>
            </div>
            
            <div class="flex-shrink-0">
                @include('livewire.match.partials._match-status-badge')
            </div>
        </div>
    </div>

    @endif

    <!-- H2H Matchups Display (Desktop view untouched; replaced by compact fixture card above on Mobile & Tablet) -->
    <div class="{{ $isAdmin ? '' : 'hidden lg:block' }} decorated-card match-room-card bg-gradient-to-b from-zinc-900 to-zinc-950 border border-zinc-850 rounded-2xl p-6 md:p-10 shadow-xl relative overflow-hidden">
        <i data-lucide="swords" aria-hidden="true" class="ui-card-watermark"></i>
        <div class="absolute inset-0 bg-gradient-to-r from-violet-600/5 to-fuchsia-600/5 pointer-events-none"></div>

        @if($embedded && ! $isAdmin)
            <div data-match-content="matchup" class="relative z-10 mb-6 flex items-start justify-between gap-3 border-b border-zinc-800 pb-4">
                <p class="text-xs font-bold text-zinc-400">{{ __('Round :value1 · Match :value2', ['value1' => ($match->round?->round_number ?? '—'), 'value2' => ($roundMatchNumber)]) }}</p>
                <div class="shrink-0">@include('livewire.match.partials._match-status-badge')</div>
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-7 items-center gap-6 md:gap-0 relative z-10">
            <!-- Player A info -->
            <div class="md:col-span-3 flex flex-col items-center md:items-end text-center md:text-right space-y-4">
                <div class="h-20 w-20 overflow-hidden rounded-full border-2 {{ $match->winner_registration_id === $match->player_a_registration_id && $match->winner_registration_id ? 'border-emerald-500' : 'border-zinc-800' }} bg-zinc-950 shadow-lg shadow-black/40">
                    @if($match->playerARegistration?->user?->profile?->avatar_url)
                        <img src="{{ $match->playerARegistration->user->profile->avatar_url }}" alt="{{ $match->playerARegistration->user->username }}" class="h-full w-full object-cover" loading="eager" fetchpriority="high">
                    @elseif($match->playerARegistration?->user)
                        <span class="flex h-full w-full items-center justify-center bg-gradient-to-br from-purple-600 to-fuchsia-600 font-orbitron text-lg font-black text-white">{{ strtoupper(substr($match->playerARegistration->user->username, 0, 2)) }}</span>
                    @else
                        <div class="flex h-full w-full items-center justify-center text-zinc-500"><i data-lucide="user" class="h-10 w-10"></i></div>
                    @endif
                </div>
                <div class="space-y-1">
                    <h2 class="text-xl font-bold text-zinc-100 truncate w-60" translate="no">
                        {{ $match->playerARegistration?->team?->name ?: ($match->playerARegistration?->user?->profile?->display_name ?: $match->playerARegistration?->user?->username ?: 'TBD') }}
                    </h2>
                    @if($match->playerARegistration?->user)
                        <p class="text-xs text-zinc-400">{{ __('Level :level · :points XP', ['level' => $match->playerARegistration->user->progression?->level ?? 1, 'points' => number_format($match->playerARegistration->user->progression?->experience_points ?? 0)]) }}</p>
                    @endif
                    <span class="block text-xs text-zinc-500 font-semibold">
                        @ @if($match->playerARegistration?->user?->username){{ $match->playerARegistration->user->username }}@else{{ 'To Be Determined' }}@endif
                    </span>
                    @if($match->winner_registration_id === $match->player_a_registration_id && $match->winner_registration_id)
                        <span class="inline-flex items-center space-x-1 text-xs font-bold text-emerald-400 uppercase tracking-wider bg-emerald-950/40 border border-emerald-900/60 rounded px-2.5 py-0.5 mt-2">
                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                            <span>{{ __('Winner') }}</span>
                        </span>
                    @elseif($match->player_a_registration_id && $match->winner_registration_id && $match->winner_registration_id === $match->player_b_registration_id)
                        <span class="inline-flex items-center space-x-1 text-xs font-bold text-rose-400 uppercase tracking-wider bg-rose-950/40 border border-rose-900/60 rounded px-2.5 py-0.5 mt-2">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                            <span>{{ __('Loser') }}</span>
                        </span>
                    @endif
                </div>
            </div>

            <!-- VS Center column -->
            <div class="md:col-span-1 flex flex-col items-center justify-center py-4 md:py-0">
                <div class="font-orbitron font-black text-2xl md:text-4xl bg-gradient-to-r from-violet-400 via-fuchsia-400 to-indigo-400 bg-clip-text text-transparent">
                    VS
                </div>
            </div>

            <!-- Player B info -->
            <div class="md:col-span-3 flex flex-col items-center md:items-start text-center md:text-left space-y-4">
                <div class="h-20 w-20 overflow-hidden rounded-full border-2 {{ $match->winner_registration_id === $match->player_b_registration_id && $match->winner_registration_id ? 'border-emerald-500' : 'border-zinc-800' }} bg-zinc-950 shadow-lg shadow-black/40">
                    @if($match->playerBRegistration?->user?->profile?->avatar_url)
                        <img src="{{ $match->playerBRegistration->user->profile->avatar_url }}" alt="{{ $match->playerBRegistration->user->username }}" class="h-full w-full object-cover" loading="eager" fetchpriority="high">
                    @elseif($match->playerBRegistration?->user)
                        <span class="flex h-full w-full items-center justify-center bg-gradient-to-br from-blue-600 to-indigo-600 font-orbitron text-lg font-black text-white">{{ strtoupper(substr($match->playerBRegistration->user->username, 0, 2)) }}</span>
                    @else
                        <div class="flex h-full w-full items-center justify-center text-zinc-500"><i data-lucide="user" class="h-10 w-10"></i></div>
                    @endif
                </div>
                <div class="space-y-1">
                    <h2 class="text-xl font-bold text-zinc-100 truncate w-60" translate="no">
                        {{ $match->playerBRegistration?->team?->name ?: ($match->playerBRegistration?->user?->profile?->display_name ?: $match->playerBRegistration?->user?->username ?: 'TBD') }}
                    </h2>
                    @if($match->playerBRegistration?->user)
                        <p class="text-xs text-zinc-400">{{ __('Level :level · :points XP', ['level' => $match->playerBRegistration->user->progression?->level ?? 1, 'points' => number_format($match->playerBRegistration->user->progression?->experience_points ?? 0)]) }}</p>
                    @endif
                    <span class="block text-xs text-zinc-500 font-semibold">
                        @ @if($match->playerBRegistration?->user?->username){{ $match->playerBRegistration->user->username }}@else{{ 'To Be Determined' }}@endif
                    </span>
                    @if($match->winner_registration_id === $match->player_b_registration_id && $match->winner_registration_id)
                        <span class="inline-flex items-center space-x-1 text-xs font-bold text-emerald-400 uppercase tracking-wider bg-emerald-950/40 border border-emerald-900/60 rounded px-2.5 py-0.5 mt-2">
                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                            <span>{{ __('Winner') }}</span>
                        </span>
                    @elseif($match->player_b_registration_id && $match->winner_registration_id && $match->winner_registration_id === $match->player_a_registration_id)
                        <span class="inline-flex items-center space-x-1 text-xs font-bold text-rose-400 uppercase tracking-wider bg-rose-950/40 border border-rose-900/60 rounded px-2.5 py-0.5 mt-2">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                            <span>{{ __('Loser') }}</span>
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($isAdmin)
        @include('livewire.match.partials._game-connection-details')
    @endif

    <div x-data="{
        resultPanelTab: 'submit',
        selectResultPanel(tab) {
            this.resultPanelTab = tab;
            if (@js(! $isAdmin)) this.$nextTick(() => scrollToMatchContent(this.$root, tab));
        }
    }" @tournament-content-opened.window="if ($event.detail.matchUuid === @js($match->uuid)) resultPanelTab = 'submit'" @tournament-result-selected.window="if ($event.detail.tournamentUuid === @js($match->tournament->uuid)) resultPanelTab = 'submit'" class="match-result-workspace space-y-6">
        <nav class="match-result-tabs grid grid-cols-2 gap-2 rounded-2xl border border-zinc-800/60 bg-zinc-900/40 p-1.5" aria-label="Match result sections">
            <button type="button" @click="selectResultPanel('submit')" :aria-pressed="resultPanelTab === 'submit'" :class="resultPanelTab === 'submit' ? 'match-result-tab-active bg-violet-600 text-white shadow-lg' : ''" class="inline-flex min-w-0 items-center justify-center gap-2 rounded-xl px-3 py-3 text-[9px] font-black uppercase tracking-wider text-zinc-500 transition hover:bg-zinc-800 hover:text-white sm:text-[10px]">
                <i data-lucide="clipboard-check" class="h-4 w-4 shrink-0"></i><span class="truncate">Submit Results</span>
            </button>
            <button type="button" @click="selectResultPanel('submissions')" :aria-pressed="resultPanelTab === 'submissions'" :class="resultPanelTab === 'submissions' ? 'match-result-tab-active bg-violet-600 text-white shadow-lg' : ''" class="inline-flex min-w-0 items-center justify-center gap-2 rounded-xl px-3 py-3 text-[9px] font-black uppercase tracking-wider text-zinc-500 transition hover:bg-zinc-800 hover:text-white sm:text-[10px]">
                <i data-lucide="history" class="h-4 w-4 shrink-0"></i><span class="truncate">{{ __('Submissions (:value1)', ['value1' => ($match->resultSubmissions->count())]) }}</span>
            </button>
        </nav>

    <!-- Match Participant Hub Actions -->
    @if($isParticipant || $isAdmin)
        <div class="space-y-6">
            
            <!-- Admin Control (Only visible to Admin) -->
            @if($isAdmin)
                <div class="bg-indigo-950/20 border border-indigo-500/30 rounded-2xl p-5 md:p-6">
                    <div class="flex items-center space-x-2 border-b border-indigo-500/20 pb-3 mb-4">
                        <i data-lucide="shield-check" class="w-5 h-5 text-indigo-400"></i>
                        <h3 class="text-sm font-black font-orbitron tracking-widest text-indigo-100 uppercase">ADMIN OVERRIDE CONTROLS</h3>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <p class="text-xs text-indigo-300/80 mb-2 w-full">As an administrator, you can manually declare the winner and finalize this match instantly.</p>
                        @if($match->playerARegistration)
                            <button wire:click="adminCompleteMatch({{ $match->player_a_registration_id }})" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg text-[10px] font-bold uppercase tracking-widest">{{ __('Force Win: :value1', ['value1' => ($match->playerARegistration?->user?->username)]) }}</button>
                        @endif
                        @if($match->playerBRegistration)
                            <button wire:click="adminCompleteMatch({{ $match->player_b_registration_id }})" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg text-[10px] font-bold uppercase tracking-widest">{{ __('Force Win: :value1', ['value1' => ($match->playerBRegistration?->user?->username)]) }}</button>
                        @endif
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-500/20 text-indigo-400 border border-indigo-500/50 uppercase tracking-widest">
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-400 mr-1.5 animate-pulse"></span>
                            ADMIN ACTIVE
                        </span>
                    </div>
                </div>
            @endif

            <div x-show="resultPanelTab === 'submit'" class="space-y-3">
                @include('livewire.match.partials._play-status-alerts')
            </div>

            <!-- Result Submission or Dispute info -->
            <div data-match-panel="submit" x-show="resultPanelTab === 'submit'" x-cloak class="decorated-card match-room-card bg-zinc-900 border border-zinc-850 rounded-2xl p-5 md:p-6 space-y-6">
                <i data-lucide="clipboard-check" aria-hidden="true" class="ui-card-watermark"></i>
                @php
                    $statusVal = $match->status->value ?? $match->status;
                    $activeRematchVotes = $match->rematchVotes->where('expires_at', '>', now());
                    $hasVotedForRematch = $activeRematchVotes->contains('user_id', Auth::id());
                @endphp

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-850 pb-3">
                    <h2 class="text-lg font-bold font-orbitron tracking-wide text-zinc-100 uppercase">SUBMIT RESULTS</h2>
                    @if((int) $match->tournament->workflow_version !== 2 && $isParticipant && in_array($statusVal, ['in_progress', 'waiting_for_confirmation', 'result_submitted']))
                        <button type="button" wire:click="voteForRematch" wire:loading.attr="disabled" wire:target="voteForRematch" @disabled($hasVotedForRematch)
                            title="Both players must agree before a replacement match is created."
                            class="inline-flex items-center gap-1.5 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-amber-200 transition-colors hover:bg-amber-500/20 disabled:cursor-not-allowed disabled:opacity-60">
                            <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                            {{ $hasVotedForRematch ? 'Rematch requested' : ($activeRematchVotes->count() ? 'Agree to rematch' : 'Request rematch') }}
                        </button>
                    @endif
                </div>

                @if($isProviderManaged ?? false)
                    @php
                        $isTerminalMatch = in_array($statusVal, ['completed', 'forfeited'], true);
                        $extStatus = $externalMatchGame?->status;
                        $attemptNum = $externalMatchGame?->attempt_number ?? max(1, (int) ($match->active_attempt_number ?? 1));

                        if ($isTerminalMatch) {
                            $badgeLabel = __('Attempt #:num · Completed', ['num' => $attemptNum]);
                            $badgeClasses = 'border-emerald-400/40 bg-emerald-500/15 text-emerald-200';
                        } elseif ($extStatus === \App\Modules\Match\Models\ExternalMatchGame::STATUS_NEEDS_ADMIN_REVIEW) {
                            $badgeLabel = __('Attempt #:num · Admin Review', ['num' => $attemptNum]);
                            $badgeClasses = 'border-amber-400/45 bg-amber-500/15 text-amber-200';
                        } elseif ($extStatus === \App\Modules\Match\Models\ExternalMatchGame::STATUS_CREATED && $externalMatchGame?->play_url) {
                            $badgeLabel = __('Attempt #:num · Live Board', ['num' => $attemptNum]);
                            $badgeClasses = 'border-cyan-400/40 bg-cyan-500/15 text-cyan-200';
                        } else {
                            $badgeLabel = __('Attempt #:num · Preparing', ['num' => $attemptNum]);
                            $badgeClasses = 'border-zinc-700 bg-zinc-900 text-zinc-300';
                        }
                    @endphp

                    <div
                        class="playstrategy-match-card rounded-2xl border border-cyan-500/30 bg-zinc-950/85 p-5 space-y-4"
                        @if(! $isTerminalMatch && $extStatus === \App\Modules\Match\Models\ExternalMatchGame::STATUS_CREATED && $externalMatchGame?->play_url)
                            wire:poll.12s.visible="pollPlayStrategyResult"
                        @endif
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-cyan-300 font-orbitron">{{ __('PlayStrategy Automated Match') }}</p>
                                <p class="mt-1 text-xs text-zinc-300">{{ __('Actual gameplay takes place on PlayStrategy. Verified results sync automatically once the game finishes.') }}</p>
                            </div>
                            <span class="rounded-full border px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-wider {{ $badgeClasses }}">
                                {{ $badgeLabel }}
                            </span>
                        </div>

                        @if($isTerminalMatch)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-xs text-emerald-100">
                                <span class="font-semibold">{{ __('This PlayStrategy match has been finalized.') }}</span>
                                @if($externalMatchGame && $externalMatchGame->play_url)
                                    <a href="{{ $externalMatchGame->play_url }}" target="_blank" rel="noopener noreferrer" class="playstrategy-btn-secondary inline-flex min-h-[40px] items-center justify-center gap-2 rounded-xl border border-cyan-400/45 bg-cyan-500/15 px-4 py-2 text-xs font-bold uppercase tracking-wider text-cyan-100 transition hover:bg-cyan-500/25">
                                        <span>{{ __('View Game on PlayStrategy') }}</span>
                                        <span aria-hidden="true">↗</span>
                                    </a>
                                @endif
                            </div>
                        @elseif($extStatus === \App\Modules\Match\Models\ExternalMatchGame::STATUS_NEEDS_ADMIN_REVIEW)
                            @php
                                $isAbortedGame = in_array(strtolower((string) $externalMatchGame->provider_status), ['aborted', 'nostart'], true);
                            @endphp
                            <div role="alert" class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs text-amber-100 space-y-3">
                                <div>
                                    <p class="font-bold text-amber-200">
                                        {{ $isAbortedGame ? __('Match Disputed — Game Aborted on PlayStrategy') : __('Admin review required') }}
                                    </p>
                                    <p class="mt-1 leading-relaxed text-amber-100/90">
                                        @if($isAbortedGame)
                                            {{ __('This game ended as aborted on PlayStrategy without an official winner (for example, no moves were played or the game was aborted early). Please upload a screenshot below in the Dispute Manager so an admin can review and resolve this match.') }}
                                        @else
                                            {{ $externalMatchGame->last_error }} {{ __('Please upload a screenshot below in the Dispute Manager for admin review.') }}
                                        @endif
                                    </p>
                                </div>
                                @if($externalMatchGame->play_url)
                                    <a href="{{ $externalMatchGame->play_url }}" target="_blank" rel="noopener noreferrer" class="playstrategy-btn-secondary inline-flex min-h-[40px] items-center justify-center gap-2 rounded-xl border border-amber-400/45 bg-amber-500/15 px-4 py-2 text-xs font-bold uppercase tracking-wider text-amber-100 transition hover:bg-amber-500/25">
                                        <span>{{ __('View Game on PlayStrategy') }}</span>
                                        <span aria-hidden="true">↗</span>
                                    </a>
                                @endif
                            </div>
                        @elseif($externalMatchGame && $externalMatchGame->play_url)
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <a href="{{ $externalMatchGame->play_url }}" target="_blank" rel="noopener noreferrer" class="playstrategy-btn-primary inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-emerald-500 px-5 py-2.5 text-xs font-black uppercase tracking-wider text-zinc-950 shadow-lg shadow-emerald-500/20 transition hover:bg-emerald-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300">
                                    <span>{{ __('Play Match on PlayStrategy') }}</span>
                                    <span aria-hidden="true">↗</span>
                                </a>
                                <span class="inline-flex items-center gap-2 text-xs font-semibold text-cyan-200">
                                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse" aria-hidden="true"></span>
                                    <span>{{ __('Auto-syncing result from PlayStrategy…') }}</span>
                                </span>
                            </div>
                        @else
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-800 bg-zinc-900/70 p-4 text-xs text-zinc-300">
                                <span>{{ __('Preparing your PlayStrategy match board. This page refreshes automatically.') }}</span>
                                @if($isAdmin)
                                    <button type="button" wire:click="adminCreatePlayStrategyGame" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-indigo-500">{{ __('Create Board Now') }}</button>
                                @endif
                            </div>
                        @endif
                    </div>
                @elseif($isResultConflict && $activeDispute)
                    <div data-match-content="dispute" role="alert" class="rounded-xl border border-red-500/40 bg-red-950/25 p-5 text-red-100">
                        <div class="flex items-center gap-2 text-sm font-bold"><i data-lucide="shield-alert" class="h-5 w-5"></i>{{ $match->resolution_reason === 'unconfirmed_result_timeout' ? __('Result requires review') : __('Result conflict detected') }}</div>
                        <p class="mt-2 text-xs leading-relaxed text-red-100/80">{{ $match->resolution_reason === 'unconfirmed_result_timeout' ? __('A loss or draw was reported without an opponent response before the deadline. Upload a screenshot for review. You may also provide a written reason.') : __('The results conflict. Upload a screenshot for review. You may also provide a written reason.') }}</p>
                        @if($isParticipant && ! $hasSubmittedDisputeEvidence)
                            <button type="button" @click="$dispatch('open-dispute-statement')" class="mt-4 rounded-lg bg-red-600 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-red-500">Submit dispute details</button>
                        @elseif($isParticipant && ! ($canResubmitDisputeEvidence ?? false))
                            <p class="mt-3 text-xs font-semibold text-emerald-300">{{ __('Your dispute response has been submitted.') }}</p>
                        @endif
                        @if(! empty($disputeReviewStatus))
                            @php
                                $reviewToneClasses = match ($disputeReviewStatus['tone']) {
                                    'pending' => 'border-cyan-400/40 bg-cyan-950/35 text-cyan-100',
                                    'resubmit' => 'border-rose-400/50 bg-rose-950/45 text-rose-100',
                                    'waiting' => 'border-indigo-400/40 bg-indigo-950/35 text-indigo-100',
                                    default => 'border-amber-400/45 bg-amber-950/35 text-amber-100',
                                };
                                $reviewBadgeClasses = match ($disputeReviewStatus['tone']) {
                                    'pending' => 'border-cyan-400/40 bg-cyan-500/20 text-cyan-200 animate-pulse',
                                    'resubmit' => 'border-rose-400/50 bg-rose-500/20 text-rose-200 animate-pulse',
                                    'waiting' => 'border-indigo-400/40 bg-indigo-500/20 text-indigo-200',
                                    default => 'border-amber-400/45 bg-amber-500/20 text-amber-200',
                                };
                            @endphp
                            <div role="status" @if($disputeReviewStatus['tone'] === 'pending') wire:poll.3s.visible @endif class="mt-4 rounded-xl border p-4 space-y-3 {{ $reviewToneClasses }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-2 text-xs font-bold">
                                        @if($disputeReviewStatus['tone'] === 'pending')
                                            <span class="h-3.5 w-3.5 rounded-full border-2 border-cyan-300/30 border-t-cyan-300 animate-spin" aria-hidden="true"></span>
                                        @elseif($disputeReviewStatus['tone'] === 'resubmit')
                                            <i data-lucide="alert-triangle" class="h-4 w-4 text-rose-300" aria-hidden="true"></i>
                                        @endif
                                        {{ $disputeReviewStatus['title'] }}
                                    </span>
                                    <span class="rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $reviewBadgeClasses }}">{{ $disputeReviewStatus['badge'] }}</span>
                                </div>
                                <p class="text-xs leading-relaxed opacity-90">{{ $disputeReviewStatus['body'] }}</p>

                                @if(! empty($disputeReviewStatus['deadline_ms']))
                                    <div wire:key="resubmit-clock-{{ $isResultConflict ? 'conflict' : 'manager' }}-{{ $activeDispute->id }}-{{ $disputeReviewStatus['deadline_ms'] }}"
                                         x-data="{ ...matchResultTimer(@js($disputeReviewStatus['deadline_ms']), @js(now()->getTimestampMs())), refreshed: false }"
                                         x-effect="if (expired && !refreshed) { refreshed = true; setTimeout(() => $wire.$refresh(), 600); }"
                                         class="flex items-center justify-between gap-3 rounded-lg border border-amber-400/35 bg-black/35 px-3 py-2 text-xs">
                                        <span class="font-bold uppercase tracking-wider text-amber-200">{{ $disputeReviewStatus['deadline_label'] ?? __('Time remaining') }}</span>
                                        <span data-testid="resubmission-deadline-timer" class="font-orbitron text-sm font-black text-amber-300" x-text="expired ? '0m 0s' : formatTime(timeLeft)"></span>
                                    </div>
                                @endif

                                @if(! empty($disputeReviewStatus['feedback']))
                                    <div class="rounded-lg border border-rose-400/40 bg-black/30 px-3 py-2.5 text-xs text-rose-100">
                                        <span class="block text-[10px] font-black uppercase tracking-wider text-rose-300">{{ __('Issue Detected') }}</span>
                                        <p class="mt-1 leading-relaxed">{{ $disputeReviewStatus['feedback'] }}</p>
                                    </div>
                                @endif

                                @if(! empty($disputeReviewStatus['warning']))
                                    <div class="rounded-lg border border-amber-400/45 bg-amber-950/50 px-3 py-2.5 text-xs text-amber-100">
                                        <span class="block text-[10px] font-black uppercase tracking-wider text-amber-300">{{ __('Important Policy Warning') }}</span>
                                        <p class="mt-1 leading-relaxed">{{ $disputeReviewStatus['warning'] }}</p>
                                    </div>
                                @endif

                                @if($canResubmitDisputeEvidence ?? false)
                                    <form wire:submit.prevent="submitDisputeStatement" class="space-y-3 border-t border-rose-400/25 pt-3">
                                        <div>
                                            <label for="resubmit-conflict-reason" class="mb-1 block text-[11px] font-bold text-rose-100">{{ __('Additional note') }} <span class="font-normal text-rose-200/70">({{ __('optional') }})</span></label>
                                            <textarea id="resubmit-conflict-reason" wire:model="disputeReason" rows="2" maxlength="2000" placeholder="{{ __('Explain your resubmitted screenshot (min 10 characters if provided)…') }}" class="w-full rounded-lg border border-rose-500/35 bg-zinc-950 px-3 py-2 text-xs text-white focus:border-rose-400 focus:outline-none"></textarea>
                                            @error('disputeReason') <p class="mt-1 text-xs text-red-300">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label for="resubmit-conflict-proof" class="mb-1 block text-[11px] font-bold text-rose-100">{{ __('Upload corrected screenshot (Final Attempt 2 of 2)') }}</label>
                                            <input id="resubmit-conflict-proof" wire:model="evidenceFile" type="file" required accept="image/png,image/jpeg,image/webp" class="block w-full rounded-lg border border-rose-500/35 bg-zinc-950 p-2 text-xs text-zinc-200 file:mr-3 file:rounded-md file:border-0 file:bg-rose-600 file:px-3 file:py-1.5 file:font-bold file:text-white">
                                            <p class="mt-1 text-[10px] text-rose-200/70">{{ __('PNG, JPG, or WEBP; max 2 MB. Must clearly show the final match scoreboard.') }}</p>
                                            <p wire:loading wire:target="evidenceFile" class="mt-1 text-xs font-semibold text-amber-300">{{ __('Uploading screenshot…') }}</p>
                                            @error('evidenceFile') <p class="mt-1 text-xs text-red-300">{{ $message }}</p> @enderror
                                        </div>
                                        <button type="submit" wire:loading.attr="disabled" wire:target="submitDisputeStatement,evidenceFile" class="w-full rounded-lg bg-rose-600 px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-white transition hover:bg-rose-500 disabled:cursor-wait disabled:opacity-60">
                                            <span wire:loading.remove wire:target="submitDisputeStatement">{{ __('Resubmit Screenshot (Final Attempt 2 of 2)') }}</span>
                                            <span wire:loading wire:target="submitDisputeStatement">{{ __('Resubmitting…') }}</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @elseif(((int) $match->tournament->workflow_version === 2 && in_array($statusVal, ['in_progress', 'waiting_for_confirmation']) && !$isSubmitter) || ((int) $match->tournament->workflow_version !== 2 && $statusVal === 'in_progress'))
                    <form wire:submit.prevent="submitResult" class="space-y-4">
                        @if((int) $match->tournament->workflow_version === 2 && $statusVal === 'waiting_for_confirmation')
                            <div role="alert" class="flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-amber-100"
                                 wire:key="opponent-result-clock-{{ $match->uuid }}-{{ $activeAttempt?->result_deadline_at?->getTimestampMs() ?? 'none' }}"
                                 x-data="matchResultTimer(@js($activeAttempt?->result_deadline_at?->getTimestampMs()), @js(now()->getTimestampMs()))">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-amber-300">
                                    <i data-lucide="triangle-alert" class="h-5 w-5"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-black uppercase tracking-wider text-amber-200">Opponent result reported</p>
                                    <p class="mt-1 text-sm leading-relaxed">{{ __('Your opponent submitted a result. You have :value1 minutes to report your result. Submit before the timer expires to avoid an automatic loss.', ['value1' => (max(1, (int) ($match->tournament->waiting_result_time ?: 5)))]) }}</p>
                                <p data-testid="result-deadline-timer" class="mt-2 font-orbitron text-xl font-black text-amber-300" x-text="formatTime(timeLeft)"></p>
                                </div>
                            </div>
                        @endif

                        <!-- Select Winner -->
                        <div>
                            <span class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-2">{{ (int) $match->tournament->workflow_version === 2 ? 'Your Result' : 'Declare Winner' }}</span>
                            @if((int) $match->tournament->workflow_version === 2)
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    @foreach(['win' => 'Win', 'loss' => 'Lost', 'draw' => 'Draw'] as $value => $label)
                                        <label class="player-result-option flex cursor-pointer items-center gap-3 rounded-xl border {{ $resultOutcome === $value ? 'border-violet-500' : 'border-zinc-800' }} bg-zinc-950 p-3.5 hover:border-zinc-700">
                                            <input wire:model.live="resultOutcome" type="radio" value="{{ $value }}" class="h-4 w-4 text-violet-600">
                                            <span class="text-sm font-semibold text-zinc-200">{{ __($label) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('resultOutcome') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                            @else
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <!-- Player A -->
                                @if($match->player_a_registration_id)
                                    <label class="player-result-option flex items-center space-x-3 bg-zinc-950 border {{ $winnerRegistrationId === $match->player_a_registration_id ? 'border-violet-500' : 'border-zinc-800' }} rounded-xl p-3.5 cursor-pointer hover:border-zinc-700 transition-colors">
                                        <input wire:model="winnerRegistrationId" type="radio" value="{{ $match->player_a_registration_id }}" class="h-4 w-4 text-violet-600 border-zinc-800 focus:ring-violet-500 focus:ring-offset-zinc-900">
                                        <span class="text-sm font-semibold text-zinc-200">{{ __(':value1 (Side A)', ['value1' => ($match->playerARegistration?->team?->name ?: $match->playerARegistration?->user?->username)]) }}</span>
                                    </label>
                                @endif
                                
                                <!-- Player B -->
                                @if($match->player_b_registration_id)
                                    <label class="player-result-option flex items-center space-x-3 bg-zinc-950 border {{ $winnerRegistrationId === $match->player_b_registration_id ? 'border-violet-500' : 'border-zinc-800' }} rounded-xl p-3.5 cursor-pointer hover:border-zinc-700 transition-colors">
                                        <input wire:model="winnerRegistrationId" type="radio" value="{{ $match->player_b_registration_id }}" class="h-4 w-4 text-violet-600 border-zinc-800 focus:ring-violet-500 focus:ring-offset-zinc-900">
                                        <span class="text-sm font-semibold text-zinc-200">{{ __(':value1 (Side B)', ['value1' => ($match->playerBRegistration?->team?->name ?: $match->playerBRegistration?->user?->username)]) }}</span>
                                    </label>
                                @endif
                            </div>
                            @error('winnerRegistrationId') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                            @endif
                        </div>

                        <!-- Notes -->
                        <div>
                            <label for="notes" class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider">Submission Notes (Optional)</label>
                            <textarea wire:model="notes" id="notes" rows="3"
                                class="mt-1.5 block w-full px-3 py-2.5 bg-zinc-950 border border-zinc-800 rounded-lg text-sm text-zinc-200 placeholder-zinc-600 focus:outline-none focus:ring-1 focus:ring-violet-500 focus:border-violet-500 transition-all duration-200"
                                placeholder="E.g., Match won 2-1. Good game!"></textarea>
                            @error('notes') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Proof Upload -->
                        <div>
                            <label for="submissionProof" class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-2">Upload Proof (Optional)</label>
                            <div class="bg-zinc-950 border border-zinc-800 rounded-lg p-4 text-center cursor-pointer relative hover:border-zinc-700 transition-colors">
                                <input wire:model="submissionProof" id="submissionProof" type="file" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                <div class="space-y-1.5 text-zinc-400">
                                    <i data-lucide="upload-cloud" class="w-6 h-6 mx-auto text-zinc-500"></i>
                                    <p class="text-[10px] font-bold">
                                        {{ $submissionProof ? $submissionProof->getClientOriginalName() : 'Click to upload match screenshot' }}
                                    </p>
                                </div>
                            </div>
                            @error('submissionProof') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Submit Button -->
                        <div class="flex flex-col space-y-4 pt-2 border-t border-zinc-800/50" wire:key="submission-clock-{{ $match->uuid }}-{{ $activeAttempt?->attempt_number ?? 1 }}-{{ $activeAttempt?->result_deadline_at?->getTimestampMs() ?? 'none' }}" x-data="matchResultTimer(@js(((int) $match->tournament->workflow_version === 2 ? $activeAttempt?->result_deadline_at : ($match->started_at?->copy() ?? now())->addMinutes($match->tournament->waiting_result_time))?->getTimestampMs()), @js(now()->getTimestampMs()))">
                            @if((int) $match->tournament->workflow_version === 2 && !$activeAttempt?->result_deadline_at)
                                <div class="mb-2 text-center text-[10px] font-bold uppercase tracking-widest text-zinc-500">{{ __('The :value1-minute response timer starts after the first submission.', ['value1' => ($match->tournament->waiting_result_time ?: 5)]) }}</div>
                            @else
                                <div class="mb-2 text-center text-[10px] font-bold uppercase tracking-widest text-zinc-500">SUBMISSION DEADLINE: <span class="text-amber-400" x-text="formatTime(timeLeft)"></span></div>
                            @endif

                            <button type="submit" :disabled="expired" wire:loading.attr="disabled" wire:target="submitResult,submissionProof"
                                class="w-full flex justify-center py-3 px-4 border border-transparent text-sm font-bold rounded-lg text-white bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 transition-all duration-200 shadow-md shadow-violet-900/20 uppercase tracking-widest font-orbitron disabled:cursor-not-allowed disabled:opacity-50">
                                <span x-show="!expired">Submit Match Results</span>
                                <span x-show="expired" x-cloak>Submission Time Expired</span>
                            </button>
                            
                            {{-- Keep the manual dispute control available for legacy V1 only. V2 creates disputes automatically when the result pair conflicts. --}}
                            @if((int) $match->tournament->workflow_version !== 2)
                            <div class="space-y-3">
                                <div class="flex items-center space-x-2">
                                    <div class="h-px flex-grow bg-zinc-800"></div>
                                    <span class="text-[9px] font-bold text-zinc-600 uppercase tracking-[0.2em]">Conflict / Dispute</span>
                                    <div class="h-px flex-grow bg-zinc-800"></div>
                                </div>
                                
                                <textarea wire:model="disputeReason" rows="2" class="w-full bg-zinc-950 border border-zinc-800 rounded-lg px-3 py-2 text-xs text-zinc-300 focus:outline-none focus:border-red-500/50" placeholder="Explain what happened (optional)"></textarea>
                                @error('disputeReason') <span class="text-[10px] text-red-500 block">{{ $message }}</span> @enderror
                                <label class="relative flex cursor-pointer items-center gap-3 rounded-lg border border-red-900/40 bg-zinc-950 px-3 py-2.5 text-xs text-zinc-400 hover:border-red-700/60">
                                    <input wire:model="evidenceFile" type="file" accept="image/png,image/jpeg,image/webp" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
                                    <i data-lucide="image-plus" class="h-4 w-4 text-red-400"></i><span>{{ $evidenceFile ? $evidenceFile->getClientOriginalName() : 'Add screenshot proof (optional)' }}</span>
                                </label>
                                @error('evidenceFile') <span class="text-[10px] text-red-500 block">{{ $message }}</span> @enderror
                                
                                <button type="button" wire:click="openDispute"
                                    class="match-open-dispute-button w-full !bg-red-600 border border-red-700 hover:!bg-red-700 hover:border-red-800 !text-white font-bold text-[10px] py-2 rounded-lg transition-colors duration-200 uppercase tracking-widest font-orbitron">
                                    Open Official Dispute
                                </button>
                            </div>
                            @endif
                        </div>

                    </form>
                @elseif((int) $match->tournament->workflow_version !== 2 && $statusVal === 'waiting_for_confirmation' && !$isSubmitter)
                    <div class="space-y-4" wire:key="legacy-confirmation-clock-{{ $match->uuid }}-{{ $match->result_submitted_at?->getTimestampMs() }}" x-data="matchResultTimer(@js($match->result_submitted_at?->copy()->addMinutes($match->tournament->waiting_result_time)->getTimestampMs() ?? now()->getTimestampMs()), @js(now()->getTimestampMs()))">
                        <p class="text-sm text-zinc-400">
                            Your opponent has submitted a match result. Please confirm it to finalize the match before time runs out: 
                            <span class="font-black text-amber-400" x-text="formatTime(timeLeft)"></span>.
                        </p>
                        
                        <div class="space-y-2">
                            <label for="disputeReason" class="block text-[10px] font-bold text-zinc-500 uppercase tracking-widest">Want to dispute instead? (Reason optional)</label>
                            <textarea wire:model="disputeReason" id="disputeReason" rows="2" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl px-4 py-2 text-xs text-zinc-200 focus:outline-none focus:border-red-500" placeholder="Describe the issue (optional)"></textarea>
                            @error('disputeReason') <span class="text-[10px] text-red-500 block">{{ $message }}</span> @enderror
                            <label class="relative flex cursor-pointer items-center gap-3 rounded-xl border border-red-900/40 bg-zinc-950 px-4 py-3 text-xs text-zinc-400 hover:border-red-700/60">
                                <input wire:model="evidenceFile" type="file" accept="image/png,image/jpeg,image/webp" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
                                <i data-lucide="image-plus" class="h-4 w-4 text-red-400"></i><span>{{ $evidenceFile ? $evidenceFile->getClientOriginalName() : 'Add screenshot proof (optional)' }}</span>
                            </label>
                            @error('evidenceFile') <span class="text-[10px] text-red-500 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <button type="button" wire:click="confirmResult" wire:confirm="Confirm the result claimed by your opponent? This immediately finalizes the match."
                                wire:loading.attr="disabled" wire:target="confirmResult"
                                class="flex justify-center py-2.5 px-4 border border-transparent text-sm font-bold rounded-lg text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-60">
                                <span wire:loading.remove wire:target="confirmResult">Confirm Result</span><span wire:loading wire:target="confirmResult">Confirming…</span>
                            </button>
                            <button type="button" wire:click="openDispute" wire:loading.attr="disabled" wire:target="openDispute"
                                class="match-open-dispute-button border border-red-700 !bg-red-600 font-bold text-sm py-2.5 px-4 rounded-lg !text-white transition-colors hover:border-red-800 hover:!bg-red-700 disabled:cursor-not-allowed disabled:opacity-60">
                                <span wire:loading.remove wire:target="openDispute">Open Dispute</span><span wire:loading wire:target="openDispute">Opening dispute…</span>
                            </button>
                        </div>
                    </div>
                @else
                    <div class="bg-zinc-950/40 border border-zinc-800 rounded-xl p-6 text-center text-zinc-500">
                        <i data-lucide="lock" class="w-6 h-6 mx-auto text-zinc-650 mb-2"></i>
                        @if($submissionUnavailableMessage)
                            <p class="text-xs font-semibold text-zinc-300">{{ $submissionUnavailableMessage }}</p>
                        @elseif($statusVal === 'ready' && $isParticipant)
                            <p class="text-xs font-semibold text-zinc-300">The match starts automatically.</p>
                            <p class="mt-1 text-[11px]">Result submission opens when the tournament starts.</p>
                        @else
                            <p class="text-xs font-semibold">Results can be submitted once the match is in progress.</p>
                        @endif
                    </div>
                @endif

                @if($isParticipant && in_array($statusVal, ['completed', 'forfeited'], true))
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-800 bg-zinc-950/60 px-4 py-3 text-xs">
                        @if($hasSubmittedMatchReport ?? false)
                            <span class="font-semibold text-emerald-300">{{ __('Your match report / feedback has been submitted for admin review.') }}</span>
                        @else
                            <p class="text-zinc-400">{{ __('Believe there was an incorrect ruling or issue with this match?') }}</p>
                            <button
                                type="button"
                                wire:click="openMatchReportModal"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3.5 py-2 text-[11px] font-bold uppercase tracking-wider text-amber-200 transition hover:bg-amber-500/20"
                            >
                                <i data-lucide="flag" class="h-3.5 w-3.5"></i>
                                <span>{{ __('Report Match / Provide Feedback') }}</span>
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Dispute & Evidence Upload Panel -->
            @if($activeDispute && ! $isResultConflict)
            <div data-match-content="dispute" x-show="resultPanelTab === 'submit'" x-cloak class="decorated-card match-room-card bg-zinc-900 border border-zinc-850 rounded-2xl p-5 md:p-6 space-y-6">
                <i data-lucide="shield-alert" aria-hidden="true" class="ui-card-watermark"></i>
                <h2 class="text-lg font-bold font-orbitron tracking-wide text-zinc-100 uppercase border-b border-zinc-850 pb-3">
                    DISPUTE MANAGER
                </h2>

                    <div class="space-y-4">
                        <div class="bg-red-950/25 border border-red-900/40 rounded-xl p-4 space-y-2 text-red-400">
                            <div class="flex items-center space-x-2 font-bold text-sm">
                                <i data-lucide="alert-triangle" class="w-4 h-4"></i>
                                <span>{{ ($isProviderManaged ?? false) && in_array(strtolower((string) ($externalMatchGame?->provider_status ?? '')), ['aborted', 'nostart'], true) ? __('Dispute Opened — PlayStrategy Game Aborted') : __('Active Dispute Logged') }}</span>
                            </div>
                            <p class="text-xs text-red-400/85 leading-relaxed">
                                @if(($isProviderManaged ?? false) && in_array(strtolower((string) ($externalMatchGame?->provider_status ?? '')), ['aborted', 'nostart'], true))
                                    {{ __('This match is disputed because the PlayStrategy game was aborted without an official winner. Please upload a screenshot (PNG, JPG, or WEBP, max 2MB) showing what happened so an admin can review and resolve this match.') }}
                                @elseif(($isProviderManaged ?? false) && !empty($activeDispute->reason))
                                    {{ $activeDispute->reason }} {{ __('Each participant may upload one screenshot (PNG, JPG, or WEBP, max 2MB) for admin review.') }}
                                @else
                                    {{ __('A dispute has been opened for this match. Each participant may submit one screenshot evidence file (PNG, JPG, or WEBP, max 2MB) for admins to review and declare the correct bracket winner.') }}
                                @endif
                            </p>
                        </div>

                        @if($isParticipant && !$hasSubmittedDisputeEvidence)
                        <!-- Evidence Form: one immutable submission per participant -->
                        <form wire:submit.prevent="submitEvidence" class="space-y-4">
                            <div>
                                <label for="evidenceFile" class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-2">Upload Evidence File</label>
                                <div class="bg-zinc-950 border border-zinc-800 rounded-lg p-4 text-center cursor-pointer relative hover:border-zinc-700 transition-colors">
                                    <input wire:model="evidenceFile" id="evidenceFile" type="file" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                    <div class="space-y-1.5 text-zinc-400">
                                        <i data-lucide="upload-cloud" class="w-8 h-8 mx-auto text-zinc-500"></i>
                                        <p class="text-xs font-bold">
                                            {{ $evidenceFile ? $evidenceFile->getClientOriginalName() : 'Click or drag file to upload' }}
                                        </p>
                                        <p class="text-[10px] text-zinc-600">
                                            Images only: PNG, JPG, WEBP &mdash; max 2MB.
                                        </p>
                                    </div>
                                </div>
                                @error('evidenceFile') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <button type="submit" 
                                class="w-full flex justify-center py-2.5 px-4 border border-transparent text-sm font-bold rounded-lg text-white bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 hover:to-rose-500 transition-all duration-200 shadow-md shadow-red-900/20">
                                Submit Evidence File
                            </button>
                        </form>
                        @elseif($isParticipant && ! ($canResubmitDisputeEvidence ?? false))
                            <div class="rounded-xl border border-emerald-800/50 bg-emerald-950/20 p-4 text-center text-xs font-semibold text-emerald-300">
                                {{ ($disputeReviewStatus['tone'] ?? null) === 'pending'
                                    ? __('Your evidence has been submitted and is currently under automated review.')
                                    : __('Your evidence has been submitted and is now locked for admin review.') }}
                            </div>
                        @elseif(! $isParticipant)
                            <div class="rounded-xl border border-zinc-800 bg-zinc-950/50 p-4 text-center text-xs text-zinc-400">
                                Evidence submissions are available only to the two match participants.
                            </div>
                        @endif

                        @if(! empty($disputeReviewStatus))
                            @php
                                $reviewToneClasses = match ($disputeReviewStatus['tone']) {
                                    'pending' => 'border-cyan-400/40 bg-cyan-950/35 text-cyan-100',
                                    'resubmit' => 'border-rose-400/50 bg-rose-950/45 text-rose-100',
                                    'waiting' => 'border-indigo-400/40 bg-indigo-950/35 text-indigo-100',
                                    default => 'border-amber-400/45 bg-amber-950/35 text-amber-100',
                                };
                                $reviewBadgeClasses = match ($disputeReviewStatus['tone']) {
                                    'pending' => 'border-cyan-400/40 bg-cyan-500/20 text-cyan-200 animate-pulse',
                                    'resubmit' => 'border-rose-400/50 bg-rose-500/20 text-rose-200 animate-pulse',
                                    'waiting' => 'border-indigo-400/40 bg-indigo-500/20 text-indigo-200',
                                    default => 'border-amber-400/45 bg-amber-500/20 text-amber-200',
                                };
                            @endphp
                            <div role="status" @if($disputeReviewStatus['tone'] === 'pending') wire:poll.3s.visible @endif class="rounded-xl border p-4 space-y-3 {{ $reviewToneClasses }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-2 text-xs font-bold">
                                        @if($disputeReviewStatus['tone'] === 'pending')
                                            <span class="h-3.5 w-3.5 rounded-full border-2 border-cyan-300/30 border-t-cyan-300 animate-spin" aria-hidden="true"></span>
                                        @elseif($disputeReviewStatus['tone'] === 'resubmit')
                                            <i data-lucide="alert-triangle" class="h-4 w-4 text-rose-300" aria-hidden="true"></i>
                                        @endif
                                        {{ $disputeReviewStatus['title'] }}
                                    </span>
                                    <span class="rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $reviewBadgeClasses }}">{{ $disputeReviewStatus['badge'] }}</span>
                                </div>
                                <p class="text-xs leading-relaxed opacity-90">{{ $disputeReviewStatus['body'] }}</p>

                                @if(! empty($disputeReviewStatus['deadline_ms']))
                                    <div wire:key="resubmit-clock-{{ $isResultConflict ? 'conflict' : 'manager' }}-{{ $activeDispute->id }}-{{ $disputeReviewStatus['deadline_ms'] }}"
                                         x-data="{ ...matchResultTimer(@js($disputeReviewStatus['deadline_ms']), @js(now()->getTimestampMs())), refreshed: false }"
                                         x-effect="if (expired && !refreshed) { refreshed = true; setTimeout(() => $wire.$refresh(), 600); }"
                                         class="flex items-center justify-between gap-3 rounded-lg border border-amber-400/35 bg-black/35 px-3 py-2 text-xs">
                                        <span class="font-bold uppercase tracking-wider text-amber-200">{{ $disputeReviewStatus['deadline_label'] ?? __('Time remaining') }}</span>
                                        <span data-testid="resubmission-deadline-timer" class="font-orbitron text-sm font-black text-amber-300" x-text="expired ? '0m 0s' : formatTime(timeLeft)"></span>
                                    </div>
                                @endif

                                @if(! empty($disputeReviewStatus['feedback']))
                                    <div class="rounded-lg border border-rose-400/40 bg-black/30 px-3 py-2.5 text-xs text-rose-100">
                                        <span class="block text-[10px] font-black uppercase tracking-wider text-rose-300">{{ __('Issue Detected') }}</span>
                                        <p class="mt-1 leading-relaxed">{{ $disputeReviewStatus['feedback'] }}</p>
                                    </div>
                                @endif

                                @if(! empty($disputeReviewStatus['warning']))
                                    <div class="rounded-lg border border-amber-400/45 bg-amber-950/50 px-3 py-2.5 text-xs text-amber-100">
                                        <span class="block text-[10px] font-black uppercase tracking-wider text-amber-300">{{ __('Important Policy Warning') }}</span>
                                        <p class="mt-1 leading-relaxed">{{ $disputeReviewStatus['warning'] }}</p>
                                    </div>
                                @endif

                                @if($canResubmitDisputeEvidence ?? false)
                                    <form wire:submit.prevent="submitEvidence" class="space-y-3 border-t border-rose-400/25 pt-3">
                                        <div>
                                            <label for="resubmitEvidenceFile" class="block text-xs font-semibold text-rose-100 uppercase tracking-wider mb-2">{{ __('Upload Corrected Screenshot (Final Attempt 2 of 2)') }}</label>
                                            <div class="bg-zinc-950 border border-rose-500/35 rounded-lg p-4 text-center cursor-pointer relative hover:border-rose-400 transition-colors">
                                                <input wire:model="evidenceFile" id="resubmitEvidenceFile" type="file" accept="image/png,image/jpeg,image/webp" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                                <div class="space-y-1.5 text-zinc-300">
                                                    <i data-lucide="upload-cloud" class="w-7 h-7 mx-auto text-rose-400"></i>
                                                    <p class="text-xs font-bold">
                                                        {{ $evidenceFile ? $evidenceFile->getClientOriginalName() : __('Click or drag corrected screenshot to upload') }}
                                                    </p>
                                                    <p class="text-[10px] text-zinc-500">
                                                        {{ __('Images only: PNG, JPG, WEBP — max 2MB.') }}
                                                    </p>
                                                </div>
                                            </div>
                                            @error('evidenceFile') <span class="text-xs text-red-300 mt-1 block">{{ $message }}</span> @enderror
                                        </div>

                                        <button type="submit" wire:loading.attr="disabled" wire:target="submitEvidence,evidenceFile"
                                            class="w-full flex justify-center py-2.5 px-4 border border-transparent text-xs font-bold uppercase tracking-wider rounded-lg text-white bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 transition-all duration-200 shadow-md shadow-rose-900/20 disabled:opacity-60">
                                            <span wire:loading.remove wire:target="submitEvidence">{{ __('Resubmit Screenshot (Final Attempt 2 of 2)') }}</span>
                                            <span wire:loading wire:target="submitEvidence">{{ __('Resubmitting…') }}</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
            </div>
            @endif
        </div>
    @endif

    <!-- Results Submissions log -->
    <div data-match-panel="submissions" x-show="resultPanelTab === 'submissions'" x-cloak class="decorated-card match-room-card bg-zinc-900 border border-zinc-850 rounded-2xl p-5 md:p-6 space-y-4">
        <i data-lucide="history" aria-hidden="true" class="ui-card-watermark"></i>
        <h2 class="text-lg font-bold font-orbitron tracking-wide text-zinc-100 uppercase border-b border-zinc-850 pb-3">
            SUBMISSIONS LOG
        </h2>

        @if($match->resultSubmissions->count() > 0)
            <div class="space-y-4">
                @foreach($match->resultSubmissions as $sub)
                    <div class="bg-zinc-950 border border-zinc-850 rounded-xl p-4 flex items-start justify-between gap-4">
                        <div class="space-y-1">
                            <span class="block text-xs font-bold text-zinc-300">{{ __('Submitted by: :value1', ['value1' => ($sub->user?->username)]) }}</span>
                            @if($sub->notes)
                                <p class="text-xs text-zinc-500 italic leading-relaxed">
                                    "{{ $sub->notes }}"
                                </p>
                            @endif
                            @if($sub->proof_path)
                                <div class="mt-2">
                                    <a href="/storage/{{ $sub->proof_path }}" target="_blank" class="inline-flex items-center space-x-1.5 text-[10px] font-bold text-violet-400 hover:text-violet-300 transition-colors uppercase tracking-wider">
                                        <i data-lucide="image" class="w-3 h-3"></i>
                                        <span>View Proof</span>
                                    </a>
                                </div>
                            @endif
                        </div>
                        <span class="text-[10px] text-zinc-500 font-semibold uppercase tracking-wider">
                            {{ $sub->submitted_at?->diffForHumans() }}
                        </span>
                    </div>
                @endforeach
            </div>
        @else
            <div class="text-center py-6 text-xs text-zinc-650 font-semibold">
                No result submissions logged yet.
            </div>
        @endif
    </div>

    <!-- Active Disputes & Evidence files -->
    @if($match->disputes->isNotEmpty())
    <div x-show="resultPanelTab === 'submissions'" x-cloak class="decorated-card match-room-card bg-zinc-900 border border-zinc-850 rounded-2xl p-5 md:p-6 space-y-4">
        <i data-lucide="file-warning" aria-hidden="true" class="ui-card-watermark"></i>
        <h2 class="text-lg font-bold font-orbitron tracking-wide text-zinc-100 uppercase border-b border-zinc-850 pb-3">
            DISPUTES & EVIDENCE FILES
        </h2>

            <div class="space-y-6">
                @foreach($match->disputes as $disp)
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-zinc-300">{{ __('Dispute #:value1 (Opened: :value2)', ['value1' => ($disp->id), 'value2' => ($disp->created_at?->copy()->setTimezone(app(\App\Modules\Tournament\Services\TournamentTimezone::class)->value())->format('M d, Y · H:i T'))]) }}</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider border rounded px-2 py-0.5 {{ $disp->status->value === 'RESOLVED' ? 'bg-zinc-800 text-zinc-400 border-zinc-800' : 'bg-red-950/30 text-red-400 border-red-900/40' }}">
                                {{ $disp->status->value }}
                            </span>
                        </div>
                        
                        <!-- Evidence Files -->
                        @if($disp->evidence->count() > 0)
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 pl-4">
                                    @foreach($disp->evidence as $ev)
                                    <div class="bg-zinc-950 border border-zinc-850 rounded-xl p-3 flex items-center space-x-2.5">
                                        <i data-lucide="{{ $ev->file_path ? 'image' : 'message-square-text' }}" class="w-4 h-4 text-violet-400"></i>
                                        <div class="truncate">
                                            @if($ev->file_path)
                                                <a href="{{ route('match.evidence.show', $ev->uuid) }}" target="_blank" class="block text-xs font-semibold text-zinc-300 hover:text-violet-400 transition-colors truncate">{{ __('Evidence File #:value1', ['value1' => ($ev->id)]) }}</a>
                                            @else
                                                <span class="block text-xs font-semibold text-zinc-300">{{ __('Dispute response #:value1 (no screenshot attached)', ['value1' => ($ev->id)]) }}</span>
                                            @endif
                                            <span class="block text-[9px] text-zinc-600">{{ __('Uploaded by: :value1', ['value1' => ($ev->uploadedBy?->username ?? 'Player')]) }} · {{ (int) ($ev->attempt_number ?? 1) > 1 ? __('Attempt #:num (Resubmission)', ['num' => $ev->attempt_number]) : __('Attempt #1') }}</span>
                                        </div>
                                    </div>
                                    @if($ev->reason)
                                        <p class="text-xs leading-relaxed text-zinc-300 sm:col-span-2 md:col-span-3">{{ $ev->uploadedBy?->username ?? 'Player' }}: {{ $ev->reason }}</p>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <p class="text-[10px] text-zinc-600 italic pl-4">No evidence files uploaded yet for this dispute.</p>
                        @endif
                    </div>
                @endforeach
            </div>
    </div>
    @endif
    </div>

    @if(! $isAdmin)
        <div class="hidden lg:block">
            @include('livewire.match.partials._game-connection-details')
        </div>
    @endif

    @if($showMatchReportModal && $isParticipant && in_array($match->status->value ?? $match->status, ['completed', 'forfeited'], true))
        <div class="fixed inset-0 z-[110] flex items-center justify-center overflow-y-auto bg-black/80 p-4 backdrop-blur-sm" role="presentation" @keydown.escape.window="$wire.set('showMatchReportModal', false)">
            <div role="dialog" aria-modal="true" aria-labelledby="match-report-title" class="w-full max-w-lg rounded-2xl border border-amber-500/35 bg-zinc-900 p-5 shadow-2xl sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="match-report-title" class="font-orbitron text-base font-bold uppercase tracking-wide text-white">{{ __('Report Match / Provide Feedback') }}</h2>
                        <p class="mt-1 text-xs leading-relaxed text-zinc-400">{{ __('Submit a ruling petition, report an issue with this finalized match, or share feedback with tournament admins.') }}</p>
                    </div>
                    <button type="button" wire:click="$set('showMatchReportModal', false)" aria-label="{{ __('Close') }}" class="rounded-lg p-1 text-zinc-400 hover:bg-zinc-800 hover:text-white">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form wire:submit.prevent="submitMatchReport" class="mt-5 space-y-4">
                    <div>
                        <label for="match-report-type" class="mb-2 block text-xs font-bold uppercase tracking-wider text-zinc-300">{{ __('Category') }}</label>
                        <select id="match-report-type" wire:model="matchReportType" class="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-2.5 text-sm text-white focus:border-amber-400 focus:outline-none">
                            <option value="ruling_appeal">{{ __('Ruling Petition / Incorrect Result') }}</option>
                            <option value="report_match">{{ __('Report Match / Unsportsmanlike Conduct') }}</option>
                            <option value="feedback">{{ __('Provide Match Feedback') }}</option>
                        </select>
                        @error('matchReportType') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="match-report-message" class="mb-2 block text-xs font-bold uppercase tracking-wider text-zinc-300">{{ __('Details') }}</label>
                        <textarea id="match-report-message" wire:model="matchReportMessage" rows="4" maxlength="2000" placeholder="{{ __('Explain what happened, why the ruling should be reviewed, or share your feedback…') }}" class="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-2.5 text-sm text-white focus:border-amber-400 focus:outline-none"></textarea>
                        @error('matchReportMessage') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="button" wire:click="$set('showMatchReportModal', false)" class="rounded-xl border border-zinc-700 px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-zinc-300 hover:bg-zinc-800">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="submitMatchReport" class="rounded-xl bg-amber-500 px-4 py-2.5 text-xs font-black uppercase tracking-wider text-zinc-950 hover:bg-amber-400 disabled:opacity-60">
                            <span wire:loading.remove wire:target="submitMatchReport">{{ __('Submit Report') }}</span>
                            <span wire:loading wire:target="submitMatchReport">{{ __('Submitting…') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($isResultConflict && $activeDispute && $isParticipant && ! $hasSubmittedDisputeEvidence)
        <div wire:key="conflict-dispute-{{ $activeDispute->id }}" x-data="{ open: true }" @open-dispute-statement.window="open = true" @keydown.escape.window.prevent x-show="open" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-black/80 p-4" role="presentation">
            <div role="dialog" aria-modal="true" aria-labelledby="conflict-dispute-title" class="w-full max-w-lg rounded-2xl border border-red-500/40 bg-zinc-900 p-5 shadow-2xl shadow-black/60 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="conflict-dispute-title" class="font-orbitron text-lg font-bold text-white">{{ $match->resolution_reason === 'unconfirmed_result_timeout' ? __('Result requires review') : __('Result conflict detected') }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-zinc-300">{{ $match->resolution_reason === 'unconfirmed_result_timeout' ? __('A loss or draw was reported without an opponent response before the deadline. Upload a screenshot for admin review. You may also provide a written reason.') : __('The results conflict. Upload a screenshot for admin review. You may also provide a written reason.') }}</p>
                    </div>
                </div>
                <form wire:submit.prevent="submitDisputeStatement" class="mt-5 space-y-4">
                    <div>
                        <label for="conflict-dispute-reason" class="mb-2 block text-xs font-bold text-zinc-200">Reason for dispute <span class="font-normal text-zinc-500">(optional)</span></label>
                        <textarea id="conflict-dispute-reason" wire:model="disputeReason" rows="4" maxlength="2000" placeholder="Explain what happened and why your result is correct…" class="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-2.5 text-sm text-white focus:border-red-500 focus:outline-none"></textarea>
                        <p class="mt-1 text-[11px] text-zinc-500">If provided, the reason must be at least 10 characters.</p>
                        @error('disputeReason') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="conflict-dispute-proof" class="mb-2 block text-xs font-bold text-zinc-200">{{ __('Screenshot proof (required)') }}</label>
                        <input id="conflict-dispute-proof" wire:model="evidenceFile" type="file" required accept="image/png,image/jpeg,image/webp" class="block w-full rounded-xl border border-zinc-700 bg-zinc-950 p-2.5 text-xs text-zinc-300 file:mr-3 file:rounded-lg file:border-0 file:bg-red-600 file:px-3 file:py-2 file:font-bold file:text-white">
                        <p class="mt-1 text-[11px] text-zinc-500">PNG, JPG, or WEBP; up to 2 MB.</p>
                        <p wire:loading wire:target="evidenceFile" class="mt-2 text-xs font-semibold text-amber-300">Uploading screenshot…</p>
                        @error('evidenceFile') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" wire:loading.attr="disabled" wire:target="submitDisputeStatement,evidenceFile" class="w-full rounded-xl bg-red-600 px-4 py-3 text-xs font-bold uppercase tracking-wider text-white hover:bg-red-500 disabled:cursor-wait disabled:opacity-60"><span wire:loading.remove wire:target="submitDisputeStatement">Submit dispute response</span><span wire:loading wire:target="submitDisputeStatement">Submitting…</span></button>
                </form>
            </div>
        </div>
    @endif
</div>
