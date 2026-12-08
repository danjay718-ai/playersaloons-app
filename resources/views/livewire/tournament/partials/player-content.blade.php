@php
    $statusValue = $tournament->status->value ?? (string) $tournament->status;
    $isHeadToHead = $tournament->competition_type === \App\Shared\Enums\CompetitionType::HEAD_TO_HEAD;
    $joinLabel = $isHeadToHead
        ? __('Join Competition')
        : __('Join Tournament');
    $isPlayerView = $viewMode === 'guest' || ! (Auth::check() && Auth::user()->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER']));
    $statusColorClass = [
        'DRAFT' => 'text-zinc-500 border-zinc-800 bg-zinc-900/50',
        'PUBLISHED' => 'text-blue-400 border-blue-900/50 bg-blue-950/20',
        'REGISTRATION_OPEN' => 'text-emerald-400 border-emerald-900/50 bg-emerald-950/20 shadow-[0_0_15px_rgba(52,211,153,0.2)]',
        'REGISTRATION_CLOSED' => 'text-amber-400 border-amber-900/50 bg-amber-950/20',
        'CHECKIN_OPEN' => 'text-lime-400 border-lime-900/50 bg-lime-950/20',
        'CHECKIN_CLOSED' => 'text-rose-400 border-rose-900/50 bg-rose-950/20',
        'BRACKET_GENERATED' => 'text-cyan-400 border-cyan-900/50 bg-cyan-950/20',
        'ONGOING' => 'text-cyan-400 border-cyan-800/50 bg-cyan-950/30 animate-pulse shadow-[0_0_20px_rgba(34,211,238,0.25)]',
        'COMPLETED' => 'text-zinc-400 border-zinc-800 bg-zinc-900/80',
        'CANCELLED' => 'text-red-400 border-red-900/50 bg-red-950/20',
        'REFUNDED' => 'text-orange-400 border-orange-900/50 bg-orange-950/20',
    ][$statusValue] ?? 'text-zinc-500 border-zinc-800 bg-zinc-900/50';
@endphp
<div class="player-tournament-detail min-w-0 space-y-6 sm:space-y-8" wire:poll.10s.visible
     @resize.window.debounce.150ms="resizePanel()"
     @tournament-content-opened.window="if ($event.detail.tournamentUuid === @js($tournament->uuid)) { openPanel($event.detail.tab); landingTab = null; activeTab = $event.detail.tab; $nextTick(() => scrollToTab($event.detail.tab, $event.detail.focus)); }"
     x-data="{ 
         canViewRestricted: @json($canViewRestricted),
         showJoinModal: false,
         showUnderfilledNotice: false,
         bracketView: @entangle('bracketView').live,
         loadedSections: @js(array_keys($loadedSections ?? [])),
         loadingSection: null,
         scrollEnabled: @js($isPlayerView),
         realtimeChannel: null,
         realtimeRefreshTimer: null,
         initRealtime() {
             const echo = window.ensurePlayerSaloonsEcho?.();
             if (!echo) return;
             this.realtimeChannel = `tournament.{{ $tournament->uuid }}`;
             echo.channel(this.realtimeChannel).listen('.tournament.updated', () => {
                 clearTimeout(this.realtimeRefreshTimer);
                 this.realtimeRefreshTimer = setTimeout(() => this.$wire.$refresh(), 150);
             });
         },
         destroy() {
             clearTimeout(this.realtimeRefreshTimer);
             if (this.realtimeChannel) window.ensurePlayerSaloonsEcho?.()?.leave(this.realtimeChannel);
         },
         openJoinModal() {
             this.$wire.prepareRegistrationPrompt().then(() => {
                 this.showJoinModal = true;
                 this.$nextTick(() => this.$refs.joinGameId?.focus());
             });
         },
         sectionFor(tab) {
             if (['participants', 'team-lobby'].includes(tab)) return 'participants';
             if (tab === 'matches') return 'bracket';
             if (tab === 'activity') return 'activity';
             return null;
         },
         scrollToTab(tab, focus = null) {
             if (this.scrollEnabled && !this.panelOpen && this.selectedTab === tab) scrollToTournamentContent(this.$root, tab, this.bracketView, focus);
         },
         selectBracketView(view) {
             this.bracketView = view;
             this.$nextTick(() => this.scrollToTab('matches'));
         },
         async selectTab(tab, scroll = true) {
             if (scroll) {
                 this.openPanel(tab);
                 this.landingTab = null;
                 this.activeTab = tab;
             }
             if (this.panelOpen) this.$nextTick(() => { this.$refs.panelBody.scrollTop = 0; });
             if (tab === 'submit-results') this.$dispatch('tournament-result-selected', { tournamentUuid: @js($tournament->uuid) });
             const section = this.sectionFor(tab);
             if (section && !this.loadedSections.includes(section)) {
                 this.loadingSection = section;
                 try {
                     await this.$wire.loadSection(tab);
                     if (!this.loadedSections.includes(section)) this.loadedSections.push(section);
                 } finally {
                     this.loadingSection = null;
                 }
             }
             if (scroll) this.$nextTick(() => this.scrollToTab(tab));
         },
     }" 
     x-init="
         initRealtime();
         setDefaultTab(@js((int) $tournament->workflow_version === 2 && $isRegistered && $statusValue === 'ONGOING' ? 'submit-results' : 'overview'), @js(request()->query->has('activeTab') || request()->query->has('bracketView') || request()->query->has('match')));
         selectTab(selectedTab, false).then(() => { if (compactView && selectedTab === 'submit-results') $nextTick(() => scrollToTab('submit-results')); });
         const underfilledNoticeKey = 'v2_underfilled_notice_{{ $tournament->uuid }}_{{ optional($tournament->start_at)->timestamp }}';
         if (@js($shouldShowUnderfilledNotice) && !localStorage.getItem(underfilledNoticeKey)) {
             showUnderfilledNotice = true;
             localStorage.setItem(underfilledNoticeKey, 'shown');
         }
     ">
    <x-ui.toasts />

    <!-- Return Button -->
    <button onclick="history.back()" class="flex items-center space-x-2 text-zinc-500 hover:text-white transition-colors text-xs font-bold font-orbitron uppercase tracking-widest mb-6 group">
        <i data-lucide="arrow-left" class="w-4 h-4 group-hover:-translate-x-1 transition-transform"></i>
        <span>Return</span>
    </button>

    <div id="tournament-top-timer" wire:ignore></div>

    <!-- Auto-Cancel Notice -->
    @if($tournament->is_auto_cancel_underfilled)
        <div class="bg-amber-900/30 border border-amber-500/50 rounded-[1.5rem] p-4 md:px-6 mb-6 flex items-start md:items-center space-x-4 shadow-[0_0_20px_rgba(245,158,11,0.1)]">
            <div class="flex-shrink-0 w-10 h-10 rounded-full bg-amber-500/10 border border-amber-500/30 flex items-center justify-center text-amber-500 mt-1 md:mt-0">
                <i data-lucide="alert-circle" class="w-5 h-5"></i>
            </div>
            <div>
                <h3 class="text-xs font-black text-amber-400 uppercase tracking-widest">Auto-Cancel Active</h3>
                <p class="text-[11px] font-medium text-amber-200/70 mt-0.5 leading-relaxed">
                    @if((int) $tournament->workflow_version === 2)
                        The first round starts at the scheduled time once at least two teams have joined. With fewer than two, registration remains open until this occurrence ends; it is then cancelled and refunded.
                    @else
                        If this tournament does not reach the minimum required participants ({{ $tournament->min_participants }}) by the start time, it will be automatically cancelled and all entry fees will be refunded.
                    @endif
                </p>
            </div>
        </div>
    @endif

    <!-- Tournament Header Banner -->
    <div class="relative group bg-zinc-900/75 backdrop-blur-2xl border border-cyan-500/25 rounded-3xl {{ $isPlayerView ? 'p-5 md:p-7' : 'p-8 md:p-10' }} shadow-[0_24px_60px_-15px_rgba(0,0,0,0.7)] overflow-hidden">
        <!-- Background dynamic glows -->
        <div class="absolute -top-40 -right-40 w-[28rem] h-[28rem] bg-cyan-500/10 rounded-full blur-[100px] pointer-events-none"></div>
        <div class="absolute -bottom-40 -left-40 w-[28rem] h-[28rem] bg-lime-400/10 rounded-full blur-[100px] pointer-events-none"></div>
        
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-8">
            <div class="space-y-5 flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="text-[10px] font-black text-cyan-300 uppercase tracking-[0.2em] bg-cyan-950/60 border border-cyan-400/40 rounded-full px-3.5 py-1">
                        {{ $tournament->game->localizedName() }}
                    </span>
                    <span class="text-[10px] font-black uppercase tracking-[0.2em] border rounded-full px-3.5 py-1 {{ $statusColorClass }}">
                        {{ $tournament->status->label() }}
                    </span>
                    @if($isHeadToHead)
                        <span class="text-[10px] font-black text-lime-300 uppercase tracking-[0.2em] bg-lime-950/40 border border-lime-500/40 rounded-full px-3.5 py-1">{{ __('Head-to-Head • 1v1') }}</span>
                    @endif
                    @if(($tournament->team_size ?? 1) > 1)
                        <span class="text-[10px] font-black text-lime-300 uppercase tracking-[0.2em] bg-lime-950/40 border border-lime-400/40 rounded-full px-3.5 py-1">{{ __(':value1 v :value2 Teams', ['value1' => ($tournament->team_size), 'value2' => ($tournament->team_size)]) }}</span>
                    @endif
                </div>
                
                <h1 class="{{ $isPlayerView ? 'text-2xl md:text-4xl' : 'text-3xl md:text-5xl' }} font-black font-orbitron tracking-tight text-white uppercase leading-tight">
                    {{ $tournament->display_name }}@if($tournament->display_name !== $tournament->name)<span class="sr-only"> {{ $tournament->name }}</span>@endif
                </h1>
                
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 max-w-2xl rounded-2xl border border-white/10 bg-zinc-950/75 p-4">
                    <div>
                        <span class="block text-[10px] font-bold text-zinc-500 uppercase tracking-widest">{{ $isPlayerView ? __("Current Winner's Prize") : 'Current Prize Pool' }}</span>
                        <div class="mt-1 flex items-center space-x-2">
                            <i data-lucide="crown" class="w-4 h-4 text-lime-300"></i>
                            <span class="text-xl sm:text-2xl font-black text-lime-300 font-orbitron leading-none">@currencySymbol{{ number_format((float) ($isPlayerView ? ($prizeCalculation['distributions'][1] ?? 0) : $prizeCalculation['prize_pool']), 2) }}</span>
                        </div>
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold text-zinc-500 uppercase tracking-widest">Entry Fee</span>
                        <div class="mt-1 flex items-center space-x-2">
                            <i data-lucide="zap" class="w-4 h-4 text-cyan-400"></i>
                            <span class="text-lg sm:text-xl font-black text-white font-orbitron leading-none">{{ (float)$tournament->entry_fee > 0 ? \App\Shared\Support\Currency::symbol().number_format((float)$tournament->entry_fee, 2) : 'FREE' }}</span>
                        </div>
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <span class="block text-[10px] font-bold text-zinc-500 uppercase tracking-widest">Confirmed Slots</span>
                        <div class="mt-1 flex items-center space-x-2">
                            <i data-lucide="users" class="w-4 h-4 text-cyan-300"></i>
                            <span class="text-lg sm:text-xl font-black text-white font-orbitron leading-none">{{ $tournament->registrations_count }} <span class="text-sm text-zinc-500">/</span> {{ $tournament->max_participants }}</span>
                        </div>
                    </div>
                </div>
                @if((int) $tournament->workflow_version === 2)
                    <p class="text-xs text-zinc-400">{{ $isHeadToHead ? __('Two players compete in one match. Prizes are determined by PlayerSaloons and awarded based on match results according to the predefined prize structure.') : __('Estimated prize until entries close. Final prize amounts may be adjusted if the tournament starts below capacity. Prizes are set and administered by PlayerSaloons.') }}</p>
                @else
                    <p class="text-xs text-zinc-400">{{ __('Based on :value1 confirmed of :value2 players. At minimum attendance, prizes are 50% of the advertised amount and increase up to 100% as slots fill.', ['value1' => ($prizeCalculation['confirmed_count']), 'value2' => ($tournament->max_participants)]) }}</p>
                @endif
            </div>

            <!-- Main Action Area -->
            <div class="competition-main-action w-full min-w-0 flex-shrink-0 space-y-3 lg:w-72 lg:min-w-[280px]">
                @guest
                    <a href="/login" wire:navigate class="w-full flex items-center justify-center space-x-3 bg-[#c6ff3d] hover:bg-[#d5ff66] text-[#05080f] font-black py-5 px-8 rounded-2xl transition-all duration-300 shadow-[0_15px_30px_-10px_rgba(34,211,238,0.4)] text-xs uppercase tracking-[0.2em] transform hover:scale-[1.02] active:scale-[0.98]">
                        <i data-lucide="log-in" class="w-5 h-5"></i>
                        <span>Sign in to Register</span>
                    </a>
                    <p class="text-center text-[10px] text-zinc-600 font-medium">Guests can view but not join</p>
                @else
                    @if($currentMatch)
                        @php
                            $currentMatchStatus = $currentMatch->status->value ?? (string) $currentMatch->status;
                            $currentActiveDispute = $currentMatch->relationLoaded('disputes')
                                ? $currentMatch->disputes->first()
                                : null;
                            $currentDisputeAi = $currentActiveDispute?->latestAiAnalysis;
                            $currentViewerSide = $userRegistration
                                ? ((int) $currentMatch->player_a_registration_id === (int) $userRegistration->id
                                    ? \App\Modules\Match\Models\DisputeAiAnalysis::SIDE_PLAYER_A
                                    : ((int) $currentMatch->player_b_registration_id === (int) $userRegistration->id
                                        ? \App\Modules\Match\Models\DisputeAiAnalysis::SIDE_PLAYER_B
                                        : null))
                                : null;
                            $currentNeedsResubmit = $currentMatchStatus === 'disputed'
                                && $currentDisputeAi?->isResubmissionRequestedFor($currentViewerSide);
                            $currentUnderAutoReview = $currentMatchStatus === 'disputed'
                                && ($currentDisputeAi?->isInProgress() || $currentDisputeAi?->hasPendingResubmission());
                            $currentAdminReview = $currentMatchStatus === 'disputed'
                                && (bool) ($currentDisputeAi?->escalated_to_admin ?? false);

                            $currentMatchLabel = match(true) {
                                $currentNeedsResubmit => __('Resubmit Dispute Proof'),
                                $currentUnderAutoReview => __('View Automated Review'),
                                $currentMatchStatus === 'waiting_for_confirmation' => $currentMatchHasSubmittedResult ? 'View Result Status' : 'Submit Result',
                                $currentMatchStatus === 'disputed' => 'Review Match Dispute',
                                default => 'Submit Result',
                            };
                            $currentMatchStatusLabel = match(true) {
                                $currentNeedsResubmit => __('Resubmission Required'),
                                $currentUnderAutoReview => __('Under Automated Review'),
                                $currentAdminReview => __('Admin Review'),
                                (int) $tournament->workflow_version === 2 && $currentMatchStatus === 'waiting_for_confirmation' => $currentMatchHasSubmittedResult ? 'Waiting for opponent result' : __('Waiting for your result'),
                                default => $currentMatch->status->label(),
                            };
                        @endphp
                        @if((int) $tournament->workflow_version === 2)
                            <button type="button" wire:click="openMatch('{{ $currentMatch->uuid }}')" class="w-full flex items-center justify-center space-x-3 bg-[#c6ff3d] hover:bg-[#d5ff66] text-[#05080f] font-black py-5 px-8 rounded-2xl transition-all duration-300 shadow-[0_15px_30px_-10px_rgba(34,211,238,0.4)] text-xs uppercase tracking-[0.16em] transform hover:scale-[1.02] active:scale-[0.98]">
                                <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                                <span>{{ $currentMatchLabel }}</span>
                            </button>
                        @else
                            <a href="/matches/{{ $currentMatch->uuid }}" wire:navigate class="w-full flex items-center justify-center space-x-3 bg-[#c6ff3d] hover:bg-[#d5ff66] text-[#05080f] font-black py-5 px-8 rounded-2xl transition-all duration-300 shadow-[0_15px_30px_-10px_rgba(34,211,238,0.4)] text-xs uppercase tracking-[0.16em] transform hover:scale-[1.02] active:scale-[0.98]">
                                <i data-lucide="swords" class="w-5 h-5"></i>
                                <span>Open Match Room &amp; Report Result</span>
                            </a>
                        @endif
                        <p class="text-center text-[10px] font-bold uppercase tracking-wider text-cyan-400">{{ __('Round :value1 · :value2', ['value1' => ($currentMatch->round?->round_number ?? '—'), 'value2' => ($currentMatchStatusLabel)]) }}</p>
                    @elseif($isChampion)
                        <div role="status" class="w-full rounded-2xl border border-amber-400/40 bg-amber-400/10 px-6 py-5 text-center shadow-[0_0_20px_rgba(251,191,36,0.12)]">
                            <div class="flex items-center justify-center gap-2 text-amber-300">
                                <i data-lucide="trophy" class="h-5 w-5"></i>
                                <span class="text-xs font-black uppercase tracking-[0.2em]">Champion</span>
                            </div>
                        </div>
                    @elseif($isSecondPlace)
                        <div role="status" class="w-full rounded-2xl border border-zinc-300/30 bg-zinc-100/5 px-6 py-5 text-center">
                            <div class="flex items-center justify-center gap-2 text-zinc-200">
                                <i data-lucide="medal" class="h-5 w-5"></i>
                                <span class="text-xs font-black uppercase tracking-[0.2em]">Second Place</span>
                            </div>
                            <p class="mt-2 text-xs font-bold text-amber-300">{{ __('Second prize: :amount', ['amount' => \App\Shared\Support\Currency::format($secondPlacePrize)]) }}</p>
                        </div>
                    @elseif($awaitingNextMatch)
                        <div role="status" class="w-full rounded-2xl border border-cyan-500/30 bg-cyan-500/10 px-6 py-5 text-center">
                            <div class="flex items-center justify-center gap-2 text-cyan-300">
                                <i data-lucide="circle-check" class="h-5 w-5"></i>
                                <span class="text-xs font-black uppercase tracking-[0.15em]">Winner · Waiting for next match</span>
                            </div>
                        </div>
                    @elseif($hasLost)
                        <div role="alert" class="w-full rounded-2xl border border-rose-500/40 bg-rose-500/10 px-6 py-5 text-center shadow-[0_0_20px_rgba(244,63,94,0.12)]">
                            <div class="flex items-center justify-center gap-2 text-rose-300">
                                <i data-lucide="shield-x" class="h-5 w-5"></i>
                                <span class="text-xs font-black uppercase tracking-[0.2em]">Defeated</span>
                            </div>
                        </div>
                    @elseif((int) $tournament->workflow_version === 2 && $isRegistered)
                        <div class="w-full rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-8 py-5 text-center text-xs font-black uppercase tracking-[0.2em] text-emerald-400"><span>Reservation Confirmed</span></div>
                        @if($canCancelRegistration)
                            <button type="button" @click="$dispatch('open-registration-cancellation')" class="w-full rounded-xl border border-red-800/50 bg-red-950/30 px-6 py-3 text-[10px] font-bold uppercase tracking-[0.2em] text-red-400 transition hover:border-red-600/60 hover:text-red-300">{{ __('Cancel Registration') }}</button>
                        @elseif($pendingCancellationRequest)
                            <div role="status" class="w-full rounded-xl border border-amber-700/40 bg-amber-950/20 px-6 py-3 text-center text-[10px] font-bold uppercase tracking-[0.16em] text-amber-300">Cancellation request pending</div>
                        @else
                            <div role="status" class="w-full rounded-xl border border-zinc-800 bg-zinc-950/50 px-6 py-3 text-center text-[10px] font-bold uppercase tracking-[0.16em] text-zinc-500">{{ $isHeadToHead ? __('Cancellation is available only before the Head-to-Head starts.') : __('Cancellation is available only before the tournament starts.') }}</div>
                        @endif
                        @if($pendingCancellationRequest && in_array((int) Auth::id(), array_map('intval', $pendingCancellationRequest->eligible_voter_ids ?? []), true) && !$pendingCancellationRequest->votes->contains('voter_id', Auth::id()))
                            <div class="rounded-xl border border-amber-700/40 bg-amber-950/20 p-4 text-left"><p class="text-xs font-bold text-amber-200">{{ __(':value1 requested to cancel.', ['value1' => ($pendingCancellationRequest->requester?->username)]) }}</p><div class="mt-3 grid grid-cols-2 gap-2"><button wire:click="voteOnCancellation({{ $pendingCancellationRequest->id }}, true)" class="rounded-lg bg-emerald-700 px-3 py-2 text-[10px] font-black uppercase text-white">Approve</button><button wire:click="voteOnCancellation({{ $pendingCancellationRequest->id }}, false)" class="rounded-lg border border-zinc-700 px-3 py-2 text-[10px] font-black uppercase text-zinc-300">Reject</button></div></div>
                        @endif
                    @elseif($tournament->status->value === 'REGISTRATION_OPEN')
                        @if($isRegistered)
                            <div class="w-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 rounded-2xl py-5 px-8 text-center text-xs font-black uppercase tracking-[0.2em] flex items-center justify-center space-x-3 shadow-[0_0_20px_rgba(16,185,129,0.1)]">
                                <i data-lucide="shield-check" class="w-5 h-5"></i>
                                <span>Reservation Confirmed</span>
                            </div>
                            @if($canCancelRegistration)
                                <button type="button" @click="$dispatch('open-registration-cancellation')" class="w-full flex items-center justify-center space-x-2 bg-red-950/30 border border-red-800/50 hover:border-red-600/60 text-red-400 hover:text-red-300 font-bold py-3 px-6 rounded-xl transition-all duration-300 text-[10px] uppercase tracking-[0.2em]">
                                    <i data-lucide="x-circle" class="w-4 h-4"></i>
                                    <span>Cancel Registration</span>
                                </button>
                            @endif
                            @if($pendingCancellationRequest && in_array((int) Auth::id(), array_map('intval', $pendingCancellationRequest->eligible_voter_ids ?? []), true) && !$pendingCancellationRequest->votes->contains('voter_id', Auth::id()))
                                <div class="rounded-xl border border-amber-700/40 bg-amber-950/20 p-4 text-left">
                                    <p class="text-xs font-bold text-amber-200">{{ __(':value1 requested to cancel their entry.', ['value1' => ($pendingCancellationRequest->requester?->username)]) }}</p>
                                    <p class="mt-1 text-[10px] text-zinc-400">{{ __(':value1 approval(s) are required. Votes are final.', ['value1' => ($pendingCancellationRequest->required_approvals)]) }}</p>
                                    <div class="mt-3 grid grid-cols-2 gap-2">
                                        <button wire:click="voteOnCancellation({{ $pendingCancellationRequest->id }}, true)" class="rounded-lg bg-emerald-700 px-3 py-2 text-[10px] font-black uppercase text-white">Approve</button>
                                        <button wire:click="voteOnCancellation({{ $pendingCancellationRequest->id }}, false)" class="rounded-lg border border-zinc-700 px-3 py-2 text-[10px] font-black uppercase text-zinc-300">Reject</button>
                                    </div>
                                </div>
                            @endif
                        @else
                            @if(Auth::user()->hasRole('PLAYER'))
                                @if(($tournament->team_size ?? 1) > 1)
                                    <button type="button" @click="openJoinModal()" wire:loading.attr="disabled" wire:target="prepareRegistrationPrompt" class="w-full flex items-center justify-center space-x-3 bg-[#c6ff3d] hover:bg-[#d5ff66] text-[#05080f] font-black py-5 px-8 rounded-2xl transition-all duration-300 shadow-[0_15px_30px_-10px_rgba(198,255,61,0.35)] text-xs uppercase tracking-[0.2em] transform hover:scale-[1.02] active:scale-[0.98]">
                                        <i data-lucide="{{ $userTournamentTeam || $userSquad ? 'users' : 'user-plus' }}" class="w-5 h-5"></i>
                                        <span>{{ $userTournamentTeam && (int) $userTournamentTeam->leader_user_id === (int) Auth::id() ? 'Register Team' : ($userSquad ? 'Create Team From Squad' : ($isSearchingForTeam ? 'Still Finding a Team' : 'Find a Team')) }}</span>
                                    </button>
                                    @if($userTournamentTeam)
                                        <p class="text-center text-[10px] text-zinc-500 font-medium">{{ __(':value1 · :value2/:value3 players · :value4', ['value1' => ($userTournamentTeam->name), 'value2' => ($userTournamentTeam->members->count()), 'value3' => ($tournament->team_size), 'value4' => ((int) $userTournamentTeam->leader_user_id === (int) Auth::id() ? 'You are Team Leader' : 'Waiting for Team Leader')]) }}</p>
                                        @if((int) $userTournamentTeam->leader_user_id === (int) Auth::id())
                                            <div class="flex flex-wrap justify-center gap-1.5">@foreach($userTournamentTeam->members->where('user_id', '!=', Auth::id()) as $member)<button wire:click="transferTournamentTeamLeadership({{ $member->user_id }})" wire:confirm="Make {{ $member->user?->username }} the Team Leader?" class="rounded border border-zinc-800 bg-zinc-950 px-2 py-1 text-[9px] text-zinc-500 hover:text-cyan-300">{{ __('Make :value1 Leader', ['value1' => ($member->user?->username)]) }}</button>@endforeach</div>
                                        @endif
                                    @elseif(!$userSquad)
                                        <p class="text-center text-[10px] text-zinc-500 font-medium">Players are grouped for this tournament only. No charge until the team is complete.</p>
                                    @endif
                                @else
                                    <button type="button" @click="openJoinModal()" wire:loading.attr="disabled" wire:target="prepareRegistrationPrompt" class="w-full flex items-center justify-center space-x-3 bg-[#c6ff3d] hover:bg-[#d5ff66] text-[#05080f] font-black py-5 px-8 rounded-2xl transition-all duration-300 shadow-[0_15px_30px_-10px_rgba(198,255,61,0.35)] text-xs uppercase tracking-[0.2em] transform hover:scale-[1.02] active:scale-[0.98]">
                                        <i data-lucide="plus-circle" class="w-5 h-5"></i>
                                        <span>{{ $joinLabel }}</span>
                                    </button>
                                @endif
                            @else
                                <div class="w-full bg-zinc-950/60 border border-zinc-800 text-zinc-500 rounded-2xl py-5 px-8 text-center text-xs font-black uppercase tracking-[0.2em]">
                                    Only players can join tournaments
                                </div>
                            @endif
                        @endif
                    @elseif(in_array($tournament->status->value, ['REGISTRATION_CLOSED', 'CHECKIN_OPEN', 'CHECKIN_CLOSED']))
                        @if($isRegistered)
                            <div class="w-full bg-cyan-500/10 border border-cyan-500/30 text-cyan-400 rounded-2xl py-5 px-8 text-center text-xs font-black uppercase tracking-[0.2em] flex items-center justify-center space-x-3 shadow-[0_0_20px_rgba(34,211,238,0.1)]">
                                <i data-lucide="user-check" class="w-5 h-5"></i>
                                <span>Entry Locked · Preparing Matches</span>
                            </div>
                        @else
                            <div class="w-full bg-zinc-950/60 border border-zinc-800 text-zinc-600 rounded-2xl py-5 px-8 text-center text-xs font-black uppercase tracking-[0.2em]">
                                Recruitment Closed
                            </div>
                        @endif
                    @else
                        <div class="w-full bg-zinc-950/60 border border-zinc-800 text-zinc-500 rounded-2xl py-5 px-8 text-center text-xs font-black uppercase tracking-[0.2em]">
                            {{ $tournament->status->label() }}
                        </div>
                        @if(! $isRegistered && $tournament->status === \App\Shared\Enums\TournamentStatus::ONGOING)
                            <p role="status" class="text-center text-xs text-zinc-400">{{ __('You are viewing as a spectator. You have not joined this tournament.') }}</p>
                        @endif
                    @endif
                @endauth
            </div>
        </div>
    </div>

    @if($isHeadToHead && $isRegistered && Auth::user()?->hasRole('PLAYER') && $tournament->status === \App\Shared\Enums\TournamentStatus::COMPLETED)
        <section data-head-to-head-review class="flex flex-col gap-4 rounded-2xl border border-lime-500/30 bg-lime-500/5 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm font-bold text-white">{{ __('How was your Head-to-Head?') }}</h2>
                <p class="mt-1 text-xs text-zinc-400">{{ __('Share your experience. Reviews are checked before appearing publicly.') }}</p>
            </div>
            <a href="{{ route('reviews') }}" wire:navigate class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-lime-600 px-5 py-3 text-xs font-bold text-white transition hover:bg-lime-500">
                <i data-lucide="star" class="h-4 w-4" aria-hidden="true"></i>
                {{ __('Leave a review') }}
            </a>
        </section>
    @endif

    <!-- ⏱️ Countdown Timer Section -->
    @php
        $now = now();
        $timerLabel = null;
        $timerTarget = null;

        $statusVal = $tournament->status->value ?? $tournament->status;
        if ((int) $tournament->workflow_version === 2 && $statusVal === 'REGISTRATION_OPEN' && $tournament->start_at) {
            $timerLabel = __('First match begins in');
            $timerTarget = $tournament->start_at;
        } elseif ($statusVal === 'REGISTRATION_OPEN' && $tournament->registration_close_at) {
            $timerLabel = $tournament->extra_registration_started_at ? 'Extra Registration closes in' : 'Registration closes in';
            $timerTarget = $tournament->registration_close_at;
        } elseif (in_array($statusVal, ['REGISTRATION_CLOSED', 'CHECKIN_OPEN', 'CHECKIN_CLOSED']) && $tournament->start_at) {
            $timerLabel = __('First match begins in');
            $timerTarget = $tournament->start_at;
        } elseif ($statusVal === 'PUBLISHED' && $tournament->registration_open_at) {
            $timerLabel = 'Registration opens in';
            $timerTarget = $tournament->registration_open_at;
        }
    @endphp

    @if($timerLabel && $timerTarget && $timerTarget > $now)
        <template x-teleport="#tournament-top-timer">
        <div class="bg-amber-950/35 backdrop-blur-xl border border-amber-500/50 rounded-2xl px-5 py-7 sm:p-7 flex flex-col sm:flex-row items-center gap-5 sm:gap-6 shadow-[0_12px_35px_-18px_rgba(245,158,11,0.45)]"
             x-data="countdownTimer(@js($timerTarget->getTimestampMs()), @js($now->getTimestampMs()))"
             x-init="start()">
            <div class="flex items-center space-x-3 text-amber-300">
                <i data-lucide="timer" class="w-7 h-7"></i>
                <span class="text-sm font-black uppercase tracking-widest text-amber-100 sm:text-base">{{ $timerLabel }}</span>
            </div>
            <div class="flex items-center gap-2 sm:gap-3 sm:ml-auto">
                <template x-if="!expired">
                    <div class="competition-countdown-units flex items-center gap-1.5 sm:gap-2">
                        <div class="text-center">
                            <div class="bg-amber-950/75 border border-amber-500/60 rounded-xl px-3 py-3 min-w-[3.5rem] sm:min-w-[4rem] text-center shadow-inner">
                                <span class="text-2xl sm:text-3xl font-black font-orbitron text-amber-200" x-text="String(days).padStart(2,'0')"></span>
                            </div>
                            <span class="text-[10px] text-amber-300 uppercase tracking-widest font-bold mt-1.5 block">Days</span>
                        </div>
                        <span class="text-amber-400 font-black text-xl sm:text-2xl">:</span>
                        <div class="text-center">
                            <div class="bg-amber-950/75 border border-amber-500/60 rounded-xl px-3 py-3 min-w-[3.5rem] sm:min-w-[4rem] text-center shadow-inner">
                                <span class="text-2xl sm:text-3xl font-black font-orbitron text-amber-200" x-text="String(hours).padStart(2,'0')"></span>
                            </div>
                            <span class="text-[10px] text-amber-300 uppercase tracking-widest font-bold mt-1.5 block">Hrs</span>
                        </div>
                        <span class="text-amber-400 font-black text-xl sm:text-2xl">:</span>
                        <div class="text-center">
                            <div class="bg-amber-950/75 border border-amber-500/60 rounded-xl px-3 py-3 min-w-[3.5rem] sm:min-w-[4rem] text-center shadow-inner">
                                <span class="text-2xl sm:text-3xl font-black font-orbitron text-amber-200" x-text="String(minutes).padStart(2,'0')"></span>
                            </div>
                            <span class="text-[10px] text-amber-300 uppercase tracking-widest font-bold mt-1.5 block">Min</span>
                        </div>
                        <span class="text-amber-400 font-black text-xl sm:text-2xl">:</span>
                        <div class="text-center">
                            <div class="bg-amber-950/75 border border-amber-500/60 rounded-xl px-3 py-3 min-w-[3.5rem] sm:min-w-[4rem] text-center shadow-inner">
                                <span class="text-2xl sm:text-3xl font-black font-orbitron text-amber-200" x-text="String(seconds).padStart(2,'0')"></span>
                            </div>
                            <span class="text-[10px] text-amber-300 uppercase tracking-widest font-bold mt-1.5 block">Sec</span>
                        </div>
                    </div>
                </template>
                <template x-if="expired">
                    <span class="text-xs font-black text-amber-200 uppercase tracking-widest">Time's up — refresh to update status</span>
                </template>
            </div>
        </div>
        </template>
    @endif

    <!-- Navigation Tabs -->
        @php
            $tabs = [
                ['id' => 'matches', 'label' => $isHeadToHead ? __('Match') : 'Fixtures & Bracket', 'icon' => 'git-branch'],
            ];
            if ((int) $tournament->workflow_version === 2 && $isRegistered) {
                $tabs[] = ['id' => 'submit-results', 'label' => 'Submit Result', 'icon' => 'clipboard-check'];
            }
            $tabs[] = ['id' => 'participants', 'label' => 'Players (' . $tournament->registrations_count . ')', 'icon' => 'users'];
            // Add team lobby tab for team tournaments with open registration
            $isTeamTournament = ($tournament->team_size ?? 1) > 1;
            if ($isTeamTournament) {
                $tabs[] = ['id' => 'team-lobby', 'label' => 'Team Lobby', 'icon' => 'users-round'];
            }
            $streamItems = $streamService->streamsForTournament($tournament);
            if (count($streamItems) > 0) {
                $tabs[] = ['id' => 'streams', 'label' => 'Streams', 'icon' => 'radio'];
            }
            $tabs[] = ['id' => 'overview', 'label' => 'Overview', 'icon' => 'layout-dashboard'];
            $tabs[] = ['id' => 'activity', 'label' => 'Activity', 'icon' => 'activity'];
        @endphp

    <nav class="competition-section-nav grid {{ count($tabs) <= 4 ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3' }} gap-2 lg:flex lg:flex-wrap" aria-label="{{ __('Competition sections') }}">
        @foreach($tabs as $tab)
            <button
                type="button"
                data-competition-tab="{{ $tab['id'] }}"
                @click="selectTab('{{ $tab['id'] }}')"
                :aria-pressed="selectedTab === '{{ $tab['id'] }}'"
                :class="selectedTab === '{{ $tab['id'] }}' ? 'competition-section-selected' : ''"
                class="competition-section-button">
                <i data-lucide="{{ $tab['icon'] }}" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
                <span>{{ $tab['label'] }}</span>
            </button>
        @endforeach
    </nav>

    <!-- Tabs Content -->
    <dialog open x-ref="contentPanel" class="competition-panel"
         @cancel.prevent="closePanel()"
         :class="{ 'competition-panel-open': compactView && panelOpen }"
         :role="compactView && panelOpen ? 'dialog' : 'region'"
         :aria-modal="compactView && panelOpen ? 'true' : null"
         :aria-labelledby="compactView && panelOpen ? 'competition-panel-title' : null"
         x-trap.noscroll="compactView && panelOpen">
        <header x-show="compactView && panelOpen" x-cloak class="competition-panel-header">
            <button type="button" @click="closePanel()" class="competition-panel-back" aria-label="{{ __('Return to competition') }}">
                <i data-lucide="arrow-left" class="h-5 w-5" aria-hidden="true"></i><span>{{ __('Return') }}</span>
            </button>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-zinc-400">{{ $isHeadToHead ? __('Head-to-Head') : __('Tournament') }}</p>
                <h2 id="competition-panel-title" class="text-base font-bold text-white" x-text="panelTitle"></h2>
            </div>
        </header>
        <div x-ref="panelBody" class="competition-panel-body" :class="{ 'competition-panel-body-open': compactView && panelOpen }">
        @guest
            <aside x-show="selectedTab !== 'overview' || panelOpen" class="competition-guest-invite">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-white">{{ __('Your next match starts here') }}</p>
                    <p class="mt-1 text-xs leading-relaxed text-zinc-400">{{ __('Explore the competition. Create an account to join and play.') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('register') }}" class="competition-register-link">{{ __('Create account') }} <span aria-hidden="true">↗</span></a>
                    <a href="{{ route('login') }}" class="text-xs font-semibold text-zinc-300 hover:text-white">{{ __('Sign in') }}</a>
                </div>
            </aside>
        @endguest

        <div x-show="loadingSection !== null" x-cloak class="absolute inset-x-0 top-16 z-20 flex justify-center">
            <div class="rounded-xl border border-zinc-800 bg-zinc-950/90 px-5 py-3 text-[10px] font-black uppercase tracking-widest text-zinc-400 shadow-2xl">
                {{ $isHeadToHead ? __('Loading Head-to-Head data…') : __('Loading tournament data…') }}
            </div>
        </div>

        <!-- ===== OVERVIEW TAB ===== -->
        <div data-tournament-content="overview" x-show="selectedTab === 'overview'" x-transition:enter="transition ease-out duration-500" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-8 space-y-6">

                <!-- Essential Match Specs + Description -->
                <section class="rounded-3xl border border-cyan-500/20 bg-zinc-900/65 p-6 sm:p-7 space-y-6">
                    <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-4">
                        <div>
                            <p class="gr-eyebrow !mb-1"><span class="gr-slash">//</span> {{ __('Competition Brief') }}</p>
                            <h2 class="font-orbitron text-lg sm:text-xl font-black uppercase text-white">
                                {{ $isHeadToHead ? __('About this Head-to-Head') : __('Overview & Format') }}
                            </h2>
                        </div>
                        @if($tournament->frequency && $tournament->frequency !== 'one-time')
                            <span class="rounded-full border border-cyan-400/35 bg-cyan-950/50 px-3 py-1 font-orbitron text-[10px] font-bold uppercase tracking-wider text-cyan-300">
                                {{ ucfirst($tournament->frequency) }}
                            </span>
                        @endif
                    </div>

                    <!-- Streamlined 4-Card Essential Specs Row -->
                    @php
                        $format = $isHeadToHead ? __('1v1 • Two players') : __(\Illuminate\Support\Str::headline($tournament->template?->format ?? 'Single Elimination'));
                        $firstPrize = $displayPrizeCalculation['first'] ?? $prizeCalculation['distributions'][1] ?? '0.00';
                        $secondPrize = $displayPrizeCalculation['second'] ?? $prizeCalculation['distributions'][2] ?? '0.00';
                    @endphp
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-2xl border border-white/10 bg-zinc-950/70 p-3.5">
                            <span class="block text-[9px] font-bold uppercase tracking-widest text-zinc-500">Format</span>
                            <span class="mt-1 block text-sm font-semibold text-white">{{ $format }}</span>
                        </div>

                        <div class="rounded-2xl border border-white/10 bg-zinc-950/70 p-3.5">
                            <span class="block text-[9px] font-bold uppercase tracking-widest text-zinc-500">1st Prize</span>
                            <span class="mt-1 block font-orbitron text-xs sm:text-sm font-black text-lime-300">
                                @currencySymbol{{ number_format((float) $firstPrize, 2) }}
                                @if((float) $secondPrize > 0)
                                    <span class="block text-[10px] font-sans font-semibold text-zinc-400">2nd: @currencySymbol{{ number_format((float) $secondPrize, 2) }}</span>
                                @endif
                            </span>
                        </div>

                        <div class="rounded-2xl border border-white/10 bg-zinc-950/70 p-3.5">
                            <span class="block text-[9px] font-bold uppercase tracking-widest text-zinc-500">Platform</span>
                            <span class="mt-1 block truncate font-orbitron text-xs sm:text-sm font-black uppercase text-cyan-300" title="{{ $tournament->platform_names ?: 'Any' }}">{{ $tournament->platform_names ?: 'Any' }}</span>
                        </div>

                        <div class="rounded-2xl border border-white/10 bg-zinc-950/70 p-3.5">
                            <span class="block text-[9px] font-bold uppercase tracking-widest text-zinc-500">Result Window</span>
                            <span class="mt-1 block font-orbitron text-xs sm:text-sm font-black uppercase text-amber-300">
                                {{ $tournament->waiting_result_time ? __(':value1 min', ['value1' => $tournament->waiting_result_time]) : ($tournament->waiting_time ? __(':value1 min', ['value1' => $tournament->waiting_time]) : __('Standard')) }}
                            </span>
                        </div>
                    </div>

                    @if($tournament->description)
                        <div class="border-t border-white/10 pt-4 text-sm text-zinc-300">
                            <x-ui.collapsible-rich-text :content="$tournament->description" :threshold="500" :preview-height="200" />
                        </div>
                    @endif

                    @if($isV2Registration && $isHeadToHead)
                        <div class="flex items-start gap-3 rounded-2xl border border-cyan-500/30 bg-cyan-950/25 p-4 text-xs leading-relaxed text-cyan-100">
                            <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-cyan-400"></i>
                            <p>{{ __('Both players must register before the Head-to-Head can start. Play your match, then use Submit Result here to report Won, Lost or Draw. Conflicting results go to admin review.') }}</p>
                        </div>
                    @endif
                </section>

                <!-- Compact Rules Section -->
                <section class="rounded-3xl border border-cyan-500/20 bg-zinc-900/65 p-6 sm:p-7 space-y-4">
                    <div>
                        <p class="gr-eyebrow !mb-1"><span class="gr-slash">//</span> {{ __('Fair Play') }}</p>
                        <h2 class="font-orbitron text-lg sm:text-xl font-black uppercase text-white">Tournament Rules</h2>
                    </div>
                    @if($tournament->rules)
                        <x-ui.collapsible-rich-text :content="$tournament->rules" :preview-height="320" :scrollable="true" scroll-label="Tournament rules" />
                    @else
                        <ul class="grid gap-2.5 sm:grid-cols-2">
                            @foreach([
                                $isHeadToHead ? __('Both players must register before the Head-to-Head can start.') : 'Tournament entries lock when registration closes.',
                                'Standard competitive server parameters only.',
                                'Instant result reporting required post-engagement.',
                                'Disputes necessitate high-definition screenshot evidence.',
                            ] as $rule)
                                <li class="flex items-start gap-3 rounded-xl border border-white/5 bg-zinc-950/60 p-3 text-xs text-zinc-300">
                                    <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-lime-300"></i>
                                    <span>{{ $rule }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <!-- Simplified 3-Step Schedule Sidebar -->
            <div class="lg:col-span-4">
                <section class="rounded-3xl border border-cyan-500/20 bg-zinc-900/65 p-6 sm:p-7 space-y-5">
                    <div class="flex items-center justify-between border-b border-white/10 pb-4">
                        <div>
                            <p class="gr-eyebrow !mb-1"><span class="gr-slash">//</span> {{ __('Schedule') }}</p>
                            <h2 class="font-orbitron text-lg font-black uppercase text-white">Match Timeline</h2>
                        </div>
                        <span class="rounded-full border border-white/10 bg-zinc-950 px-3 py-1 font-mono text-[10px] font-bold text-zinc-400">
                            {{ app(\App\Modules\Tournament\Services\TournamentTimezone::class)->value() }}
                        </span>
                    </div>

                    <div class="relative space-y-5 pl-3">
                        @foreach([
                            ['icon' => 'calendar', 'color' => 'text-cyan-300 border-cyan-400/40', 'label' => 'Registration Opens', 'time' => $tournament->registration_open_at],
                            ['icon' => 'zap', 'color' => 'text-lime-300 border-lime-400/50', 'label' => __('First Match'), 'time' => $tournament->start_at],
                            ['icon' => 'flag', 'color' => 'text-amber-300 border-amber-400/40', 'label' => 'Estimated End', 'time' => $tournament->end_at],
                        ] as $item)
                            @php
                                $isPast = $item['time'] && \Illuminate\Support\Carbon::parse($item['time'])->isPast();
                            @endphp
                            <div class="flex items-start gap-3.5 relative z-10">
                                <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border bg-zinc-950 {{ $item['color'] }} {{ $isPast ? 'opacity-50' : '' }}">
                                    <i data-lucide="{{ $item['icon'] }}" class="h-4 w-4"></i>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <span class="block text-[10px] font-black uppercase tracking-widest {{ $isPast ? 'text-zinc-600' : 'text-zinc-400' }}">{{ $item['label'] }}</span>
                                    <span class="mt-0.5 block font-orbitron text-xs font-bold {{ $isPast ? 'text-zinc-500 line-through' : 'text-white' }}">
                                        {{ $item['time'] ? \Illuminate\Support\Carbon::parse($item['time'])->copy()->setTimezone(app(\App\Modules\Tournament\Services\TournamentTimezone::class)->value())->format('M d, Y · h:i A') : 'TBD' }}
                                    </span>
                                    @if($item['time'] && !$isPast)
                                        <span class="mt-0.5 block text-[11px] font-semibold text-cyan-300">{{ \Illuminate\Support\Carbon::parse($item['time'])->diffForHumans() }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <!-- Quick Info Specs -->
                <section class="mt-6 rounded-3xl border border-cyan-500/20 bg-zinc-900/65 p-6 sm:p-7 space-y-4">
                    <h2 class="font-orbitron text-sm font-black uppercase tracking-wider text-white">QUICK INFO</h2>
                    <div class="space-y-3 divide-y divide-white/5 text-xs">
                        <div class="flex items-center justify-between pt-2">
                            <span class="text-zinc-400 font-medium">Minimum Participants</span>
                            <span class="text-white font-bold">{{ $tournament->min_participants }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <span class="text-zinc-400 font-medium">{{ $isHeadToHead ? __('Maximum Players') : ((int) $tournament->workflow_version === 2 ? 'Maximum Teams' : 'Max Players') }}</span>
                            <span class="text-white font-bold">{{ $tournament->max_participants }} {{ ! $isHeadToHead && (int) $tournament->workflow_version === 2 ? 'teams' : __('players') }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <span class="text-zinc-400 font-medium">Registered</span>
                            <span class="text-lime-300 font-bold">{{ $tournament->registrations_count }}</span>
                        </div>
                        @if($tournament->entry_fee > 0)
                            <div class="flex items-center justify-between pt-2">
                                <span class="text-zinc-400 font-medium">Entry Fee</span>
                                <span class="text-cyan-300 font-bold">@currencySymbol{{ number_format((float)$tournament->entry_fee, 2) }}</span>
                            </div>
                        @endif
                        @if($tournament->waiting_result_time)
                            <div class="flex items-center justify-between pt-2">
                                <span class="text-zinc-400 font-medium">Result Timeout</span>
                                <span class="text-amber-300 font-bold">{{ $tournament->waiting_result_time }} min</span>
                            </div>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        @if((int) $tournament->workflow_version === 2 && $isRegistered)
            <!-- ===== SUBMIT RESULT TAB ===== -->
            <div data-tournament-content="submit-results" x-show="selectedTab === 'submit-results'" x-cloak style="display: none;" class="space-y-6">
                @if($displayMatch)
                    <livewire:match.match-detail
                        :uuid="$displayMatch->uuid"
                        :embedded="true"
                        :key="'tournament-match-'.$displayMatch->uuid.'-'.$displayMatch->status->value.'-'.$displayMatch->active_attempt_number"
                    />
                @else
                    <div class="rounded-[2rem] border border-zinc-800 bg-zinc-900/40 p-10 text-center">
                        <i data-lucide="hourglass" class="mx-auto h-10 w-10 text-zinc-700"></i>
                        <h2 class="mt-4 font-orbitron text-lg font-black uppercase tracking-widest text-white">Waiting for your match</h2>
                        <p class="mt-2 text-sm text-zinc-500">Your opponent and result form will appear here as soon as your fixture is ready.</p>
                    </div>
                @endif
            </div>
        @endif

        <!-- ===== PLAYERS TAB ===== -->
        <div data-tournament-content="participants" x-show="selectedTab === 'participants'" x-transition:enter="transition ease-out duration-500" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
            @if($tournament->registrations->count() > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                    @foreach($tournament->registrations as $reg)
                        @php
                            $memberUsername = $reg->user?->username ?? '';
                            $memberName = $reg->team?->name ?: ($reg->user?->profile?->display_name ?: $memberUsername ?: 'Player');
                            $memberAvatar = $reg->team?->logo_url ?: $reg->user?->profile?->avatar_url;
                            $memberInitials = strtoupper(substr($memberUsername ?: $memberName, 0, 2));
                        @endphp
                        <div class="group bg-zinc-900/40 backdrop-blur-md border border-zinc-800/60 rounded-2xl p-5 flex items-center space-x-4 hover:border-cyan-500/50 hover:bg-cyan-950/10 transition-all duration-300">
                            <div class="w-12 h-12 bg-zinc-950 rounded-xl border border-zinc-800 flex items-center justify-center text-zinc-300 font-black text-xs overflow-hidden shrink-0">
                                @if($memberAvatar)
                                    <img src="{{ $memberAvatar }}" alt="{{ $memberName }}" class="w-full h-full object-cover" loading="lazy">
                                @else
                                    {{ $memberInitials }}
                                @endif
                            </div>
                            <div class="truncate">
                                <span class="block text-sm font-black text-white truncate font-orbitron tracking-tight">
                                    {{ $memberName }}
                                </span>
                                <span class="block text-[10px] text-zinc-600 font-black uppercase tracking-widest truncate">
                                    @if($reg->team)
                                        {{ $tournament->team_size }} players • Captain @ {{ $reg->user->username }}
                                    @else
                                        @ {{ $reg->user->username }}
                                        @if(($tournament->team_size ?? 1) > 1)
                                            <span class="text-amber-500/70 ml-1">· Seeking Team</span>
                                        @endif
                                    @endif
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="bg-zinc-900/40 backdrop-blur-md border border-zinc-800 rounded-[2rem] p-20 text-center relative overflow-hidden">
                    <div class="absolute inset-0 bg-gradient-to-b from-transparent to-rose-950/5 pointer-events-none"></div>
                    <i data-lucide="users" class="w-12 h-12 mx-auto text-zinc-700 mb-4"></i>
                    <h3 class="text-lg font-black text-zinc-300 font-orbitron tracking-widest">NO WARRIORS DETECTED</h3>
                    <p class="text-xs font-medium text-zinc-500 mt-2">The recruitment roster is currently empty. Be the first to join.</p>
                </div>
            @endif
        </div>

        <!-- ===== TEAM LOBBY TAB ===== -->
        @if($isTeamTournament)
        <div data-tournament-content="team-lobby" x-show="selectedTab === 'team-lobby'" x-cloak style="display:none;" x-transition:enter="transition ease-out duration-500" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-8">
            <div class="bg-zinc-900/40 backdrop-blur-md border border-zinc-800/60 rounded-[2rem] p-8">
                <div class="flex items-center space-x-3 mb-6">
                    <span class="w-1.5 h-8 bg-amber-500 rounded-full"></span>
                    <h2 class="text-2xl font-black font-orbitron tracking-widest text-white">TEAM LOBBY</h2>
                    <span class="text-[10px] font-black text-amber-400 bg-amber-950/30 border border-amber-800/50 rounded-full px-3 py-1 uppercase tracking-widest">{{ __(':value1 v :value2', ['value1' => ($tournament->team_size), 'value2' => ($tournament->team_size)]) }}</span>
                </div>
                <p class="text-zinc-400 text-sm font-medium mb-8 leading-relaxed">{{ __('Players waiting to be placed on a random team. A team is formed when enough players (:value1) are grouped together. Join the lobby and the system will match you with other solo players.', ['value1' => ($tournament->team_size)]) }}</p>

                @php
                    $soloPlayers = $tournament->registrations->filter(fn($r) => !$r->team_id);
                    $formedTeams = $tournament->registrations->filter(fn($r) => $r->team_id);
                @endphp

                @if($soloPlayers->count() > 0)
                    <h3 class="text-sm font-black uppercase tracking-widest text-zinc-500 mb-4">{{ __('Solo Players Waiting (:value1)', ['value1' => ($soloPlayers->count())]) }}</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 mb-8">
                        @foreach($soloPlayers as $reg)
                            <div class="bg-zinc-950/60 border border-amber-800/30 rounded-2xl p-4 flex items-center space-x-3 hover:border-amber-600/50 transition-colors">
                                <div class="w-10 h-10 bg-amber-950/30 rounded-xl border border-amber-800/30 flex items-center justify-center text-amber-200 font-black text-[10px] overflow-hidden shrink-0">
                                    @if($reg->user?->profile?->avatar_url)
                                        <img src="{{ $reg->user->profile->avatar_url }}" alt="{{ $reg->user->username }}" class="w-full h-full object-cover" loading="lazy">
                                    @else
                                        {{ strtoupper(substr($reg->user?->username ?? '??', 0, 2)) }}
                                    @endif
                                </div>
                                <div class="truncate">
                                    <span class="block text-sm font-bold text-white truncate" translate="no">{{ $reg->user->profile?->display_name ?: $reg->user->username }}</span>
                                    <span class="block text-[10px] text-amber-600 font-bold uppercase tracking-widest">Waiting for team</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-12 text-zinc-600">
                        <i data-lucide="users-round" class="w-12 h-12 mx-auto mb-4 opacity-30"></i>
                        <p class="text-sm font-medium">No solo players in lobby yet.</p>
                    </div>
                @endif

                @if($formedTeams->count() > 0)
                    <h3 class="text-sm font-black uppercase tracking-widest text-zinc-500 mb-4 border-t border-zinc-800/60 pt-6">{{ __('Registered Teams (:value1)', ['value1' => ($formedTeams->count())]) }}</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach($formedTeams as $reg)
                            <div class="bg-zinc-950/60 border border-cyan-800/30 rounded-2xl p-4 flex items-center space-x-3 hover:border-cyan-600/50 transition-colors">
                                <div class="w-10 h-10 bg-cyan-950/30 rounded-xl border border-cyan-800/30 flex items-center justify-center text-cyan-200 font-black text-[10px] overflow-hidden shrink-0">
                                    @if($reg->team?->logo_url)
                                        <img src="{{ $reg->team->logo_url }}" alt="{{ $reg->team->name }}" class="w-full h-full object-cover" loading="lazy">
                                    @elseif($reg->user?->profile?->avatar_url)
                                        <img src="{{ $reg->user->profile->avatar_url }}" alt="{{ $reg->user->username }}" class="w-full h-full object-cover" loading="lazy">
                                    @else
                                        {{ strtoupper(substr($reg->user?->username ?? $reg->team?->name ?? '??', 0, 2)) }}
                                    @endif
                                </div>
                                <div class="truncate">
                                    <span class="block text-sm font-bold text-white truncate">{{ $reg->team->name }}</span>
                                    <span class="block text-[10px] text-cyan-500 font-bold uppercase tracking-widest">{{ __('Captain: :value1', ['value1' => ($reg->user->username)]) }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        @endif

        <!-- ===== FIXTURES & BRACKET TAB ===== -->
        <div x-show="selectedTab === 'matches'" x-cloak style="display:none;" class="rounded-2xl border border-zinc-800/70 bg-zinc-900/30 p-2">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="selectBracketView('bracket')" :class="bracketView === 'bracket' ? 'bg-cyan-600 text-white shadow-lg' : 'text-zinc-500 hover:bg-zinc-900 hover:text-white'" class="rounded-xl px-4 py-3 text-[10px] font-black uppercase tracking-widest transition">
                    Bracket
                </button>
                <button type="button" @click="selectBracketView('fixtures')" :class="bracketView === 'fixtures' ? 'bg-cyan-600 text-white shadow-lg' : 'text-zinc-500 hover:bg-zinc-900 hover:text-white'" class="rounded-xl px-4 py-3 text-[10px] font-black uppercase tracking-widest transition">
                    Fixtures
                </button>
            </div>
        </div>

        <div data-tournament-content="matches-fixtures" x-show="selectedTab === 'matches' && bracketView === 'fixtures'" x-cloak style="display:none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-6">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-black font-orbitron tracking-widest text-white flex items-center space-x-3">
                    <span class="w-1.5 h-8 bg-cyan-500 rounded-full"></span>
                    <span>MATCH FIXTURES</span>
                </h2>
                <span class="text-[10px] text-zinc-500 font-black uppercase tracking-widest">{{ __(':value1 matches total', ['value1' => ($allMatches->count())]) }}</span>
            </div>

            @if($allMatches->count() > 0)
                @php
                    $matchesByRound = $allMatches->groupBy(fn($m) => $m->round?->round_number ?? 0);
                    $totalRounds = $rounds->count();
                    $roundNames = [];
                    for ($i = 1; $i <= $totalRounds; $i++) {
                        if ($i === $totalRounds) $roundNames[$i] = 'Grand Final';
                        elseif ($i === $totalRounds - 1) $roundNames[$i] = 'Semi Final';
                        elseif ($i === $totalRounds - 2) $roundNames[$i] = 'Quarter Final';
                        else $roundNames[$i] = 'Round ' . $i;
                    }
                @endphp

                <div class="space-y-8">
                    @foreach($matchesByRound->sortKeys() as $roundNum => $matches)
                        <div class="space-y-3">
                            <div class="flex items-center space-x-3">
                                <h3 class="text-xs font-black text-zinc-400 uppercase tracking-widest">{{ $roundNames[$roundNum] ?? 'Round ' . $roundNum }}</h3>
                                <div class="h-px flex-1 bg-zinc-800/60"></div>
                                <span class="text-[10px] text-zinc-600 font-bold">{{ $matches->count() }} {{ Str::plural('match', $matches->count()) }}</span>
                            </div>

                            <div class="space-y-3">
                                @foreach($matches as $match)
                                    @php
                                        $mStatus = $match->status->value ?? $match->status;
                                        $playerA = $match->playerARegistration?->user;
                                        $playerB = $match->playerBRegistration?->user;
                                        $playerAAvatar = $playerA?->profile?->avatar_url;
                                        $playerBAvatar = $playerB?->profile?->avatar_url;
                                        $winnerA = $match->winner_registration_id && $match->winner_registration_id === $match->player_a_registration_id;
                                        $winnerB = $match->winner_registration_id && $match->winner_registration_id === $match->player_b_registration_id;
                                        $isOngoing = in_array($mStatus, ['in_progress', 'ready', 'result_submitted', 'waiting_for_confirmation', 'disputed']);
                                        $isCompleted = in_array($mStatus, ['completed', 'forfeited']);
                                        $viewerIsA = $userRegistration && (int) $match->player_a_registration_id === (int) $userRegistration->id;
                                        $viewerIsB = $userRegistration && (int) $match->player_b_registration_id === (int) $userRegistration->id;
                                        $isViewerMatch = $viewerIsA || $viewerIsB;
                                        $viewerLostThisMatch = $isCompleted && $isViewerMatch && $match->winner_registration_id && (int) $match->winner_registration_id !== (int) $userRegistration->id;
                                    @endphp
                                    <div class="bg-zinc-900/40 backdrop-blur-md border {{ $viewerLostThisMatch ? 'border-rose-500/50 shadow-[0_0_22px_rgba(244,63,94,.12)]' : ($isOngoing ? 'border-cyan-500/40 shadow-[0_0_20px_rgba(34,211,238,0.08)]' : ($isCompleted ? 'border-zinc-800/40' : 'border-zinc-800/60')) }} rounded-2xl p-5 transition-all duration-300 hover:border-zinc-700">
                                        <div class="competition-fixture-row flex items-center gap-4">
                                            <!-- Match ID & Status -->
                                            <div class="hidden sm:flex flex-col items-center w-16 shrink-0 text-center">
                                                <span class="text-[9px] font-black text-zinc-700 uppercase tracking-widest">Match</span>
                                                <span class="text-lg font-black font-orbitron text-zinc-600">#{{ $loop->iteration }}</span>
                                                <span class="text-[9px] font-black uppercase tracking-widest px-2 py-0.5 rounded-full mt-1 {{ $isOngoing ? 'text-cyan-400 bg-cyan-950/40' : ($isCompleted ? 'text-zinc-600 bg-zinc-900' : 'text-lime-400 bg-lime-950/30') }}">
                                                    {{ $isOngoing ? 'Live' : ($isCompleted ? 'Done' : 'Soon') }}
                                                </span>
                                            </div>

                                            <!-- Player A -->
                                            <div class="competition-fixture-player min-w-0 flex-1 flex items-center gap-3 {{ $winnerA ? '' : ($isCompleted && !$winnerA && $playerA ? 'opacity-40' : '') }}">
                                                <div class="w-9 h-9 bg-zinc-950 rounded-xl border {{ $winnerA ? 'border-emerald-500/40' : 'border-zinc-800' }} flex items-center justify-center shrink-0 overflow-hidden text-[10px] font-black text-zinc-300">
                                                    @if($playerAAvatar)<img src="{{ $playerAAvatar }}" alt="{{ $playerA->username }}" class="w-full h-full object-cover" loading="lazy">@else{{ strtoupper(substr($playerA?->username ?? '??', 0, 2)) }}@endif
                                                </div>
                                                <div class="min-w-0">
                                                    <span class="block text-sm font-bold {{ $winnerA ? 'text-emerald-400' : ($playerA ? 'text-white' : 'text-zinc-700 italic') }} truncate" translate="no">
                                                        {{ $playerA?->username ?? 'TBD' }}
                                                    </span>
                                                    @if($winnerA)
                                                        <span class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Winner</span>
                                                    @endif
                                                    @if($viewerIsA)<span class="ml-1 text-[9px] font-black uppercase tracking-widest text-cyan-400">You</span>@endif
                                                    @if($viewerLostThisMatch && $viewerIsA)<span class="ml-1 text-[9px] font-black uppercase tracking-widest text-rose-400">Lost</span>@endif
                                                </div>
                                                @if($winnerA)
                                                    <i data-lucide="check-circle" class="w-4 h-4 text-emerald-400 ml-auto shrink-0"></i>
                                                @endif
                                            </div>

                                            <!-- VS Divider -->
                                            <div class="shrink-0 flex flex-col items-center">
                                                <span class="text-[10px] font-black text-zinc-700 bg-zinc-900 border border-zinc-800 rounded-lg px-2 py-1">VS</span>
                                            </div>

                                            <!-- Player B -->
                                            <div class="competition-fixture-player min-w-0 flex-1 flex items-center gap-3 justify-end text-right {{ $winnerB ? '' : ($isCompleted && !$winnerB && $playerB ? 'opacity-40' : '') }}">
                                                @if($winnerB)
                                                    <i data-lucide="check-circle" class="w-4 h-4 text-emerald-400 mr-auto shrink-0"></i>
                                                @endif
                                                <div class="min-w-0">
                                                    <span class="block text-sm font-bold {{ $winnerB ? 'text-emerald-400' : ($playerB ? 'text-white' : 'text-zinc-700 italic') }} truncate" translate="no">
                                                        {{ $playerB?->username ?? 'TBD' }}
                                                    </span>
                                                    @if($winnerB)
                                                        <span class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Winner</span>
                                                    @endif
                                                    @if($viewerIsB)<span class="ml-1 text-[9px] font-black uppercase tracking-widest text-cyan-400">You</span>@endif
                                                    @if($viewerLostThisMatch && $viewerIsB)<span class="ml-1 text-[9px] font-black uppercase tracking-widest text-rose-400">Lost</span>@endif
                                                </div>
                                                <div class="w-9 h-9 bg-zinc-950 rounded-xl border {{ $winnerB ? 'border-emerald-500/40' : 'border-zinc-800' }} flex items-center justify-center shrink-0 overflow-hidden text-[10px] font-black text-zinc-300">
                                                    @if($playerBAvatar)<img src="{{ $playerBAvatar }}" alt="{{ $playerB->username }}" class="w-full h-full object-cover" loading="lazy">@else{{ strtoupper(substr($playerB?->username ?? '??', 0, 2)) }}@endif
                                                </div>
                                            </div>

                                            <!-- Match Link -->
                                            @if((int) $tournament->workflow_version === 2 && $isViewerMatch)
                                                <button type="button" wire:click="openMatch('{{ $match->uuid }}')" aria-label="Open Submit Result" title="Open Submit Result" class="competition-fixture-action shrink-0 w-11 h-11 flex items-center justify-center bg-zinc-950 border border-zinc-800 hover:border-cyan-500/40 rounded-xl text-zinc-300 hover:text-cyan-400 transition-all duration-300">
                                                    <i data-lucide="clipboard-check" class="w-4 h-4"></i>
                                                </button>
                                            @elseif($canViewRestricted && (int) $tournament->workflow_version !== 2 && ($match->player_a_registration_id || $match->player_b_registration_id))
                                                <a href="/matches/{{ $match->uuid }}" wire:navigate aria-label="Open Match Room" title="Open Match Room" class="shrink-0 w-9 h-9 flex items-center justify-center bg-zinc-950 border border-zinc-800 hover:border-cyan-500/40 rounded-xl text-zinc-600 hover:text-cyan-400 transition-all duration-300">
                                                    <i data-lucide="external-link" class="w-4 h-4"></i>
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="bg-zinc-900/40 backdrop-blur-md border border-zinc-800 rounded-[2rem] p-20 text-center relative overflow-hidden">
                    <i data-lucide="list-ordered" class="w-12 h-12 mx-auto text-zinc-700 mb-4"></i>
                    <h3 class="text-lg font-black text-zinc-300 font-orbitron tracking-widest">NO FIXTURES YET</h3>
                    <p class="text-xs font-medium text-zinc-500 mt-2">Fixtures will appear once the bracket is generated.</p>
                </div>
            @endif
        </div>

        <div data-tournament-content="matches-bracket" x-show="selectedTab === 'matches' && bracketView === 'bracket'" x-cloak style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" class="w-full space-y-6">
            @if($rounds->isNotEmpty())
                <div class="flex items-center justify-between">
                    <h2 class="text-2xl font-black font-orbitron tracking-widest text-white flex items-center space-x-3">
                        <span class="w-1.5 h-8 bg-cyan-500 rounded-full"></span>
                        <span>{{ $isHeadToHead ? __('Head-to-Head Match') : __('TOURNAMENT BRACKET') }}</span>
                    </h2>
                    <span class="text-[10px] text-zinc-500 font-black uppercase tracking-widest">{{ __(':value1 rounds', ['value1' => ($rounds->count())]) }}</span>
                </div>

                <!-- Bracket Scroll Container -->
                <div class="overflow-x-auto pb-6 pt-2 relative" style="scrollbar-width: thin; scrollbar-color: #3f3f46 #09090b;">
                    <div class="competition-bracket-rounds flex items-stretch gap-0 min-w-max" style="--mobile-bracket-height: {{ max(1, $rounds->max(fn ($item) => $item->matches->count())) * 176 }}px">
                        @foreach($rounds as $roundIndex => $round)
                            @php
                                $roundCount = $rounds->count();
                                $isLast = $roundIndex === $roundCount - 1;
                                $roundLabel = match(true) {
                                    $isLast => 'Grand Final',
                                    $roundIndex === $roundCount - 2 => 'Semi Final',
                                    $roundIndex === $roundCount - 3 => 'Quarter Final',
                                    default => 'Round ' . $round->round_number,
                                };
                            @endphp

                            <!-- Round column -->
                            <div class="competition-bracket-round flex flex-col" style="min-width: 220px; width: 220px;">
                                <!-- Round header -->
                                <div class="relative mb-6 mx-3">
                                    <div class="absolute -inset-1 bg-gradient-to-r from-cyan-500/20 to-cyan-500/20 rounded-xl blur opacity-60"></div>
                                    <div class="relative text-center bg-zinc-950 border border-zinc-800/80 rounded-xl py-2.5 px-3 shadow-lg">
                                        <span class="font-orbitron font-black text-[9px] uppercase tracking-[0.25em] text-white">{{ $roundLabel }}</span>
                                    </div>
                                </div>

                                <!-- Matches in round with bracket layout -->
                                <div class="competition-bracket-round-body flex-1 flex flex-col relative">
                                    @php
                                        $matchCount = $round->matches->count();
                                        $nextMatches = $rounds->get($roundIndex + 1)?->matches->sortBy('id')->values();
                                    @endphp
                                    @foreach($round->matches->sortBy('id')->values() as $mIdx => $match)
                                        @php
                                            $matchStatus = $match->status->value ?? $match->status;
                                            $isMatchOngoing = in_array($matchStatus, ['ready', 'in_progress', 'result_submitted', 'waiting_for_confirmation']);
                                            $isMatchCompleted = in_array($matchStatus, ['completed', 'forfeited']);
                                            $isMatchDisputed = $matchStatus === 'disputed';
                                            $playerAUser = $match->playerARegistration?->user;
                                            $playerBUser = $match->playerBRegistration?->user;
                                            $playerAAvatar = $playerAUser?->profile?->avatar_url;
                                            $playerBAvatar = $playerBUser?->profile?->avatar_url;
                                            $isPlayerAWinner = $match->winner_registration_id && $match->winner_registration_id === $match->player_a_registration_id;
                                            $isPlayerBWinner = $match->winner_registration_id && $match->winner_registration_id === $match->player_b_registration_id;
                                            $viewerIsA = $userRegistration && (int) $match->player_a_registration_id === (int) $userRegistration->id;
                                            $viewerIsB = $userRegistration && (int) $match->player_b_registration_id === (int) $userRegistration->id;
                                            $isViewerMatch = $viewerIsA || $viewerIsB;
                                            $viewerLostThisMatch = $isMatchCompleted && $isViewerMatch && $match->winner_registration_id && (int) $match->winner_registration_id !== (int) $userRegistration->id;
                                            $advancedMatch = (int) $tournament->workflow_version === 2 && $match->winner_registration_id
                                                ? $rounds->get($roundIndex + 1)?->matches->first(fn ($candidate) => (int) $candidate->player_a_registration_id === (int) $match->winner_registration_id || (int) $candidate->player_b_registration_id === (int) $match->winner_registration_id)
                                                : null;
                                        @endphp

                                        <!-- Match card wrapper for vertical spacing -->
                                        <div data-bracket-match="{{ $match->uuid }}" class="competition-bracket-match relative flex items-center py-3" style="flex: 1 0 auto; min-height: {{ max(100, 600 / max(1, $matchCount)) }}px;">
                                            <!-- Bracket connectors (right side) - vertical bar for grouping -->
                                            @if(!$isLast && (int) $tournament->workflow_version !== 2)
                                                @if($mIdx % 2 === 0)
                                                    <!-- Top of pair: draw right connector going down -->
                                                    <div class="competition-bracket-connector absolute right-0 top-1/2 bottom-0 w-3 border-t border-r border-zinc-700/60 rounded-tr-lg" style="right: -12px; top: 50%; height: 50%;"></div>
                                                @else
                                                    <!-- Bottom of pair: draw right connector going up -->
                                                    <div class="competition-bracket-connector absolute right-0 top-0 w-3 border-b border-r border-zinc-700/60 rounded-br-lg" style="right: -12px; height: 50%;"></div>
                                                    <!-- Plain line to the next matchup -->
                                                    <div class="competition-bracket-connector absolute h-px bg-zinc-700/60" style="right: -36px; top: 50%; width: 24px;"></div>
                                                @endif
                                            @endif

                                            <!-- Match Card -->
                                            <div class="competition-bracket-card-wrap mx-3 w-full">
                                                <div class="competition-bracket-card bg-zinc-900/80 backdrop-blur-md border {{ $viewerLostThisMatch ? 'border-rose-500/60 shadow-[0_0_24px_rgba(244,63,94,.16)]' : ($isMatchOngoing ? 'border-cyan-500/50 shadow-[0_0_20px_rgba(34,211,238,0.12)]' : ($isMatchCompleted ? 'border-zinc-800/50' : 'border-zinc-800')) }} rounded-2xl overflow-hidden transition-all duration-300 hover:border-zinc-600 hover:shadow-lg group">
                                                    <!-- Match header -->
                                                    <div class="flex items-center justify-between px-3 py-2 border-b border-zinc-800/50 bg-zinc-950/50">
                                                        <span class="text-[8px] font-black text-zinc-700 uppercase tracking-widest">#{{ $mIdx + 1 }}</span>
                                                        <span class="text-[8px] font-black uppercase tracking-widest px-2 py-0.5 rounded-full {{ $isMatchOngoing ? 'text-cyan-400 bg-cyan-950/50' : ($isMatchCompleted ? 'text-emerald-400 bg-emerald-950/30' : ($isMatchDisputed ? 'text-red-400 bg-red-950/30' : 'text-lime-500 bg-lime-950/30')) }}">
                                                            {{ $isMatchOngoing ? '● Live' : ($isMatchCompleted ? 'Done' : ($isMatchDisputed ? 'Disputed' : 'Pending')) }}
                                                        </span>
                                                    </div>

                                                    <!-- Player A -->
                                                    <div class="flex items-center justify-between px-3 py-2.5 {{ $isPlayerAWinner ? 'bg-emerald-950/20' : '' }} transition-colors">
                                                        <div class="flex items-center gap-2 min-w-0">
                                                            <div class="w-6 h-6 rounded-md bg-zinc-950 border {{ $isPlayerAWinner ? 'border-emerald-500/40' : 'border-zinc-800' }} flex items-center justify-center shrink-0 overflow-hidden text-[8px] font-black text-zinc-300">
                                                                @if($playerAAvatar)<img src="{{ $playerAAvatar }}" alt="{{ $playerAUser->username }}" class="w-full h-full object-cover" loading="lazy">@else{{ strtoupper(substr($playerAUser?->username ?? '??', 0, 2)) }}@endif
                                                            </div>
                                                            <span class="text-xs font-bold truncate {{ $isPlayerAWinner ? 'text-emerald-400' : ($playerAUser ? 'text-zinc-200' : 'text-zinc-600 italic') }}" style="max-width: 120px;" translate="no">
                                                                {{ $playerAUser?->username ?? 'Waiting...' }}
                                                            </span>
                                                            @if($viewerIsA)<span class="text-[8px] font-black uppercase text-cyan-400">You</span>@endif
                                                            @if($viewerLostThisMatch && $viewerIsA)<span class="text-[8px] font-black uppercase text-rose-400">Lost</span>@endif
                                                        </div>
                                                        @if($isPlayerAWinner)
                                                            <i data-lucide="check-circle" class="w-3.5 h-3.5 text-emerald-400 shrink-0"></i>
                                                        @endif
                                                    </div>

                                                    <!-- Divider -->
                                                    <div class="flex justify-center py-1 border-y border-zinc-800/30 bg-zinc-950/30">
                                                        <span class="text-[8px] font-black text-zinc-700 uppercase tracking-widest">vs</span>
                                                    </div>

                                                    <!-- Player B -->
                                                    <div class="flex items-center justify-between px-3 py-2.5 {{ $isPlayerBWinner ? 'bg-emerald-950/20' : '' }} transition-colors">
                                                        <div class="flex items-center gap-2 min-w-0">
                                                            <div class="w-6 h-6 rounded-md bg-zinc-950 border {{ $isPlayerBWinner ? 'border-emerald-500/40' : 'border-zinc-800' }} flex items-center justify-center shrink-0 overflow-hidden text-[8px] font-black text-zinc-300">
                                                                @if($playerBAvatar)<img src="{{ $playerBAvatar }}" alt="{{ $playerBUser->username }}" class="w-full h-full object-cover" loading="lazy">@else{{ strtoupper(substr($playerBUser?->username ?? '??', 0, 2)) }}@endif
                                                            </div>
                                                            <span class="text-xs font-bold truncate {{ $isPlayerBWinner ? 'text-emerald-400' : ($playerBUser ? 'text-zinc-200' : 'text-zinc-600 italic') }}" style="max-width: 120px;" translate="no">
                                                                {{ $playerBUser?->username ?? 'Waiting...' }}
                                                            </span>
                                                            @if($viewerIsB)<span class="text-[8px] font-black uppercase text-cyan-400">You</span>@endif
                                                            @if($viewerLostThisMatch && $viewerIsB)<span class="text-[8px] font-black uppercase text-rose-400">Lost</span>@endif
                                                        </div>
                                                        @if($isPlayerBWinner)
                                                            <i data-lucide="check-circle" class="w-3.5 h-3.5 text-emerald-400 shrink-0"></i>
                                                        @endif
                                                    </div>

                                                    @if($advancedMatch)
                                                        <p class="border-t border-zinc-800/50 px-3 py-2 text-center text-[9px] font-bold text-cyan-400">{{ __('Advances to match #:match', ['match' => $advancedMatch->id]) }}</p>
                                                    @endif

                                                    <!-- Match link -->
                                                    @if((int) $tournament->workflow_version === 2 && $isViewerMatch)
                                                        <button type="button" wire:click="openMatch('{{ $match->uuid }}')" class="flex w-full items-center justify-center gap-1.5 border-t border-zinc-800/50 bg-zinc-950/40 px-3 py-2 text-[8px] font-black uppercase tracking-widest text-cyan-500 transition hover:bg-zinc-900 hover:text-cyan-300">
                                                            <span>Submit Result</span>
                                                            <i data-lucide="clipboard-check" class="w-2.5 h-2.5"></i>
                                                        </button>
                                                    @elseif($canViewRestricted && (int) $tournament->workflow_version !== 2 && ($match->player_a_registration_id || $match->player_b_registration_id))
                                                        <a href="/matches/{{ $match->uuid }}" wire:navigate class="flex items-center justify-center gap-1.5 py-2 px-3 bg-zinc-950/40 hover:bg-zinc-900 border-t border-zinc-800/50 text-[8px] font-black text-zinc-600 hover:text-cyan-400 uppercase tracking-widest transition-all duration-200">
                                                            <span>Match Room</span>
                                                            <i data-lucide="external-link" class="w-2.5 h-2.5"></i>
                                                        </a>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        {{-- V2 pairs winners on arrival; connect only their recorded destination. --}}
                                        @php
                                            $targetIndex = (int) $tournament->workflow_version === 2
                                                ? ($advancedMatch ? $nextMatches?->search(fn ($candidate) => $candidate->uuid === $advancedMatch->uuid) : false)
                                                : intdiv($mIdx, 2);
                                        @endphp
                                        @if($nextMatches && $targetIndex !== false && $targetIndex !== null && isset($nextMatches[$targetIndex]))
                                            <svg class="competition-bracket-mobile-path" viewBox="0 0 32 100" preserveAspectRatio="none" aria-hidden="true" data-bracket-from="{{ $match->uuid }}" data-bracket-to="{{ $nextMatches[$targetIndex]->uuid }}">
                                                <path d="M 0 {{ 100 * ($mIdx + 0.5) / max(1, $matchCount) }} H 16 V {{ 100 * ($targetIndex + 0.5) / $nextMatches->count() }} H 32" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke" />
                                            </svg>
                                        @endif
                                    @endforeach
                                </div>
                            </div>

                            <!-- Connector line between rounds -->
                            @if(!$isLast)
                                <div class="competition-bracket-gap competition-bracket-connector flex items-center justify-center shrink-0" style="width: 36px; align-self: center;">
                                    @if((int) $tournament->workflow_version !== 2)<div class="h-px w-6 bg-zinc-700/70"></div>@endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>

                <p class="hidden text-xs text-zinc-400 font-medium text-center lg:block">{{ __('Scroll horizontally to view all rounds') }} →</p>
            @else
                <div class="bg-zinc-900/40 backdrop-blur-md border border-zinc-800 rounded-[2.5rem] p-24 text-center relative overflow-hidden">
                    <div class="absolute inset-0 bg-gradient-to-tr from-transparent to-cyan-950/10 pointer-events-none"></div>
                    <i data-lucide="git-branch" class="w-16 h-16 mx-auto text-zinc-800 mb-6"></i>
                    <h3 class="text-xl font-black text-zinc-400 font-orbitron tracking-widest uppercase">{{ $isHeadToHead ? __('Waiting for both players') : __('Bracket Not Generated') }}</h3>
                    <p class="text-sm font-medium text-zinc-600 mt-4 max-w-sm mx-auto leading-relaxed">{{ $isHeadToHead ? __('The match and result form become available when both players are registered and the competition starts.') : __('Brackets and result submission become available automatically after tournament entries lock.') }}</p>
                </div>
            @endif
        </div>

        <!-- ===== ACTIVITY TAB ===== -->
        <div data-tournament-content="activity" x-show="selectedTab === 'activity'" x-cloak style="display: none;" x-transition:enter="transition ease-out duration-500" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
            <div class="bg-zinc-900/40 backdrop-blur-md border border-zinc-800/60 rounded-[2rem] p-8">
                <h2 class="text-2xl font-black font-orbitron tracking-widest text-white mb-8 flex items-center space-x-3">
                    <span class="w-1.5 h-8 bg-amber-500 rounded-full"></span>
                    <span>{{ $isHeadToHead ? __('Head-to-Head Activity') : __('TOURNAMENT ACTIVITY') }}</span>
                </h2>

                @if(isset($activityLogs) && $activityLogs->count() > 0)
                    <div class="space-y-6 relative before:absolute before:inset-0 before:ml-5 before:-translate-x-px md:before:mx-auto md:before:translate-x-0 before:h-full before:w-0.5 before:bg-gradient-to-b before:from-transparent before:via-zinc-800 before:to-transparent">
                        @foreach($activityLogs as $activity)
                            <div class="relative flex items-center justify-between md:justify-normal md:odd:flex-row-reverse group is-active">
                                <div class="flex items-center justify-center w-10 h-10 rounded-full border border-zinc-800 bg-zinc-900 text-zinc-500 group-[.is-active]:text-amber-500 group-[.is-active]:border-amber-500/30 group-[.is-active]:bg-amber-500/10 shrink-0 md:order-1 md:group-odd:-translate-x-1/2 md:group-even:translate-x-1/2 shadow-[0_0_15px_rgba(245,158,11,0.1)] transition-colors z-10">
                                    <i data-lucide="activity" class="w-4 h-4"></i>
                                </div>
                                <div class="w-[calc(100%-4rem)] md:w-[calc(50%-2.5rem)] p-4 rounded-2xl bg-zinc-950/50 border border-zinc-800/50 shadow-sm relative">
                                    <div class="flex flex-col space-y-1">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                            <span class="text-sm font-bold text-zinc-300">{{ $activity->description }}</span>
                                            <span class="text-[10px] font-medium text-zinc-500 whitespace-nowrap">{{ $activity->created_at->diffForHumans() }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-10">
                        <i data-lucide="activity" class="w-12 h-12 mx-auto text-zinc-700 mb-4"></i>
                        <h3 class="text-lg font-black text-zinc-400 font-orbitron tracking-widest uppercase">No Activity Yet</h3>
                        <p class="text-sm font-medium text-zinc-600 mt-2">{{ $isHeadToHead ? __('Activity will appear as the Head-to-Head progresses.') : __('Activity feed will populate as the tournament progresses.') }}</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- ===== STREAMS TAB ===== -->
        @php $streamItems = $streamService->streamsForTournament($tournament); $streamStatus = $streamService->statusLabel($tournament); @endphp
        @if(count($streamItems) > 0)
        <div data-tournament-content="streams" x-show="selectedTab === 'streams'" x-cloak style="display: none;" x-transition:enter="transition ease-out duration-500" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-6">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-black font-orbitron tracking-widest text-white flex items-center space-x-3">
                    <span class="w-1.5 h-8 bg-rose-500 rounded-full"></span>
                    <span>LIVE BROADCASTS</span>
                </h2>
                <span class="w-fit rounded-full border px-3 py-1 text-[10px] font-black uppercase tracking-widest {{ $streamStatus['class'] }}">
                    {{ $streamStatus['label'] }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-6">
                @foreach($streamItems as $stream)
                    <div class="overflow-hidden rounded-[2rem] border border-zinc-800/80 bg-zinc-950/70 shadow-2xl">
                        <div class="aspect-video bg-black">
                            <iframe
                                class="h-full w-full"
                                src="{{ $stream['embed_url'] }}"
                                title="{{ $tournament->name }} {{ $stream['label'] }} stream"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share; fullscreen"
                                allowfullscreen
                                loading="lazy"
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                        </div>
                        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-xl border border-zinc-800 bg-zinc-900 text-cyan-300">
                                    <i data-lucide="{{ $stream['icon'] }}" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-zinc-500">Streaming on</p>
                                    <p class="text-sm font-black uppercase tracking-widest text-white">{{ $stream['label'] }}</p>
                                </div>
                            </div>
                            <a href="{{ $stream['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 rounded-xl border border-zinc-800 bg-zinc-900 px-4 py-3 text-[10px] font-black uppercase tracking-widest text-zinc-300 transition hover:border-zinc-600 hover:text-white">
                                <span>{{ __('Open on :value1', ['value1' => ($stream['label'])]) }}</span>
                                <i data-lucide="external-link" class="w-4 h-4"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        </div>
    </dialog><!-- end tabs content -->

    <!-- V2 Underfilled Tournament Notice -->
    <div x-show="showUnderfilledNotice"
         x-cloak
         class="fixed inset-0 z-[100] flex items-center justify-center bg-zinc-950/85 p-4 backdrop-blur-md"
         @keydown.escape.window="showUnderfilledNotice = false">
        <div class="w-full max-w-md space-y-6 rounded-3xl border border-amber-500/30 bg-zinc-900 p-8 shadow-[0_0_50px_rgba(245,158,11,0.16)]">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full border border-amber-500/30 bg-amber-500/10 text-amber-400">
                <i data-lucide="git-branch" class="h-8 w-8"></i>
            </div>
            <div class="space-y-2 text-center">
                <h3 class="text-xl font-black uppercase tracking-widest text-white font-orbitron">{{ __('Tournament Started Below Capacity') }}</h3>
                <p class="text-sm leading-relaxed text-zinc-400">{{ __(':value1 of :value2 teams joined. An automatic BYE has been applied where needed. Final prizes have been adjusted in accordance with the tournament rules.', ['value1' => ($prizeCalculation['confirmed_count']), 'value2' => ($tournament->max_participants)]) }}</p>
            </div>
            <button type="button" @click="showUnderfilledNotice = false" class="w-full rounded-xl bg-amber-500 px-5 py-3 text-[10px] font-black uppercase tracking-widest text-zinc-950 transition hover:bg-amber-400">
                Understood
            </button>
        </div>
    </div>

    @if(Auth::check() && Auth::user()->hasRole('PLAYER') && ! $isRegistered && $tournament->status->value === 'REGISTRATION_OPEN')
        <template x-teleport="body">
            <div x-show="showJoinModal"
                 @tournament-registration-completed.window="showJoinModal = false"
                 @keydown.escape.window="showJoinModal = false"
                 @click.self="showJoinModal = false"
                 role="dialog" aria-modal="true" aria-labelledby="join-tournament-title"
                 class="theme-player fixed inset-0 z-[100] flex items-center justify-center bg-zinc-950/85 p-4 backdrop-blur-md"
                 x-transition.opacity x-cloak>
                <div class="max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-3xl border border-cyan-500/30 bg-zinc-900 p-6 shadow-[0_0_50px_rgba(34,211,238,0.12)] sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-cyan-400">Registration details</p>
                            <h2 id="join-tournament-title" class="mt-1 font-orbitron text-xl font-black text-white">{{ __('Join :value1', ['value1' => ($tournament->name)]) }}</h2>
                        </div>
                        <button type="button" @click="showJoinModal = false" aria-label="Close registration" class="rounded-lg p-2 text-zinc-400 hover:bg-zinc-800 hover:text-white">✕</button>
                    </div>
                    <p class="mt-3 text-xs leading-relaxed text-zinc-400">Enter the Game ID you want to use for this entry. You will enter it again for each new tournament or H2H join.</p>

                    @if(session('error'))
                        <p role="alert" class="mt-4 rounded-xl border border-red-500/40 bg-red-950/30 px-3 py-2 text-xs text-red-300">{{ session('error') }}</p>
                    @endif

                    <form wire:submit.prevent="register" class="mt-6 space-y-5">
                        @if($competitionPlatforms->count() > 1)
                            <div>
                                <label for="join-platform" class="mb-2 block text-xs font-bold text-zinc-300">Your platform</label>
                                <select id="join-platform" wire:model.live="selectedPlatformId" class="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-3 text-sm text-white focus:border-cyan-500 focus:outline-none">
                                    @foreach($competitionPlatforms as $platform)<option value="{{ $platform->id }}">{{ $platform->name }}</option>@endforeach
                                </select>
                                @error('selectedPlatformId')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror
                            </div>
                        @elseif($competitionPlatforms->isNotEmpty())
                            <p class="rounded-xl border border-zinc-800 bg-zinc-950/70 px-3 py-2.5 text-xs text-zinc-300">Platform: <strong class="text-white">{{ $competitionPlatforms->first()->name }}</strong></p>
                        @endif
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <label for="join-game-id" class="block text-xs font-bold text-zinc-300">{{ $gameIdSettings['label'] ?? 'Game ID / In-Game Name' }}</label>
                                @if(($isPlayStrategyGame ?? false) && !empty($linkedPlayStrategyUsername))
                                    <span class="rounded-md border border-emerald-400/40 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-300">{{ __('Synced via PlayStrategy') }}</span>
                                @endif
                            </div>

                            @if(($isPlayStrategyGame ?? false) && !empty($linkedPlayStrategyUsername))
                                <input id="join-game-id" x-ref="joinGameId" wire:model="gameIdValue" type="text" readonly class="w-full cursor-not-allowed rounded-xl border border-emerald-500/35 bg-zinc-950/90 px-3 py-3 text-sm font-semibold text-emerald-100 focus:outline-none">
                                <p class="mt-2 text-xs leading-relaxed text-zinc-400">{{ __('Automatically filled from your connected PlayStrategy account. Match boards and results sync automatically.') }}</p>
                            @elseif($isPlayStrategyGame ?? false)
                                <div class="rounded-xl border border-amber-500/35 bg-amber-950/25 p-3.5 text-xs text-amber-100">
                                    <p class="font-semibold">{{ __('Connect your PlayStrategy account before joining this tournament.') }}</p>
                                    <a href="/profile" class="mt-2.5 inline-flex items-center gap-1.5 rounded-lg border border-cyan-400/40 bg-cyan-500/15 px-3 py-2 text-[11px] font-bold uppercase tracking-wider text-cyan-100 hover:bg-cyan-500/25">
                                        <span>{{ __('Connect PlayStrategy in Profile') }}</span>
                                        <span aria-hidden="true">↗</span>
                                    </a>
                                </div>
                            @else
                                <input id="join-game-id" x-ref="joinGameId" wire:model="gameIdValue" type="text" maxlength="191" autocomplete="off" placeholder="{{ $gameIdSettings['example'] ?? 'Enter the ID opponents can find' }}" class="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-3 text-sm text-white focus:border-cyan-500 focus:outline-none" required>
                                @error('gameIdValue')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror
                                @if(!empty($gameIdSettings['instructions']))<p class="mt-2 text-xs leading-relaxed text-zinc-500">{{ $gameIdSettings['instructions'] }}</p>@endif
                            @endif
                        </div>
                        <p class="text-xs leading-relaxed text-zinc-500">{{ ($isPlayStrategyGame ?? false) ? __('Once the match starts, open your Match Room to launch your automated PlayStrategy board. Results sync automatically.') : ($isHeadToHead ? __('Once both players are registered, open Submit Result in this competition view to play and report your result.') : __('Your match starts automatically when the tournament begins. :value1', ['value1' => ((int) $tournament->workflow_version === 2 ? 'Open Submit Result to play and report your result.' : 'Open the Match Room to play and submit your result.')])) }}</p>
                        <div class="flex gap-3 pt-2">
                            <button type="button" @click="showJoinModal = false" class="flex-1 rounded-xl border border-zinc-700 px-4 py-3 text-xs font-bold uppercase tracking-wider text-zinc-300 hover:bg-zinc-800">Cancel</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="register" @disabled(($isPlayStrategyGame ?? false) && empty($linkedPlayStrategyUsername)) class="flex-1 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-bold uppercase tracking-wider text-white hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50">{{ ($tournament->team_size ?? 1) > 1 ? ($userTournamentTeam || $userSquad ? 'Register Team' : 'Find a Team') : $joinLabel }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif

    <!-- Cancel Registration Modal -->
    <template x-teleport="body">
        <div x-data="{ open: false }"
             x-show="open"
             @open-registration-cancellation.window="open = true"
             @registration-cancellation-completed.window="open = false"
             @keydown.escape.window="open = false"
             role="dialog" aria-modal="true" aria-labelledby="cancel-registration-title"
             class="theme-player fixed inset-0 z-[100] flex items-center justify-center p-4 bg-zinc-950/85 backdrop-blur-md"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             x-cloak>
            <div class="relative max-h-[90dvh] overflow-y-auto bg-zinc-900 border border-red-500/30 rounded-3xl p-8 max-w-md w-full shadow-[0_0_50px_rgba(239,68,68,0.15)] space-y-6"
                 x-transition:enter="transition ease-out duration-300 transform"
                 x-transition:enter-start="scale-95 translate-y-4"
                 x-transition:enter-end="scale-100 translate-y-0">

                <div class="mx-auto w-16 h-16 rounded-full bg-red-500/10 border border-red-500/30 flex items-center justify-center text-red-500">
                    <i data-lucide="x-circle" class="w-8 h-8"></i>
                </div>

                <div class="text-center space-y-2">
                    <h3 id="cancel-registration-title" class="text-2xl font-black font-orbitron tracking-widest text-white uppercase">Cancel Registration?</h3>
                    <p class="text-zinc-400 text-sm font-medium leading-relaxed">
                        Are you sure you want to cancel your registration for <strong class="text-white">{{ $tournament->name }}</strong>?
                        @if((int) $tournament->workflow_version === 2 && $canCancelRegistration)
                            {{ __('Confirming cancels your registration immediately and credits the refund to your wallet.') }}
                            {{ __('Requests made less than 30 minutes before start incur a cancellation fee of 10% of the entry fee. At least 30 minutes before start, there is no cancellation fee.') }}
                            @if($tournament->entry_fee > 0)
                                <span role="status" class="mt-2 block rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-amber-200">{{ __('Cancellation fee: :fee. Refund: :refund.', array_map(fn ($amount) => \App\Shared\Support\Currency::format($amount), $cancellationAmounts)) }}</span>
                            @endif
                        @elseif((int) $tournament->workflow_version === 2)
                            {{ $isHeadToHead ? __('Cancellation is unavailable because the Head-to-Head has started or another request is pending.') : __('Cancellation is unavailable because the tournament has started or another request is pending.') }}
                        @elseif($tournament->entry_fee > 0)
                            Your entry fee of <strong class="text-cyan-400">@currencySymbol{{ number_format((float)$tournament->entry_fee, 2) }}</strong> will be refunded to your wallet.
                        @endif
                    </p>
                </div>

                @if($cancellationError !== '')
                    <p role="alert" class="text-sm leading-6 text-red-400">{{ $cancellationError }}</p>
                @endif

                <div class="flex flex-col sm:flex-row gap-3 pt-2">
                    <button type="button" @click="open = false"
                            class="flex-1 py-3 rounded-xl border border-zinc-800 hover:border-zinc-700 text-[10px] font-black text-zinc-500 hover:text-white uppercase tracking-widest transition-all duration-300">
                        Keep Registration
                    </button>
                    @if((int) $tournament->workflow_version !== 2 || $canCancelRegistration)
                        <button type="button" wire:click="cancelRegistration" wire:loading.attr="disabled" wire:target="cancelRegistration"
                                class="flex-1 py-3 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 hover:to-rose-500 text-[10px] font-black text-white uppercase tracking-widest shadow-[0_10px_20px_-5px_rgba(239,68,68,0.3)] transition-all duration-300">
                            <span wire:loading.remove wire:target="cancelRegistration">{{ __('Yes, Cancel & Refund') }}</span>
                            <span wire:loading wire:target="cancelRegistration">Processing...</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

    </template>

</div>
