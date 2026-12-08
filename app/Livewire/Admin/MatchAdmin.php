<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Modules\CMS\Models\Game;
use App\Modules\Identity\Actions\ApplyComplianceBlockAction;
use App\Modules\Identity\Actions\IssueDisputeStrikeAction;
use App\Modules\Identity\Models\User;
use App\Modules\Match\Actions\DispatchAiDisputeAnalysisAction;
use App\Modules\Match\Actions\OverrideMatchResultAction;
use App\Modules\Match\Actions\ResolveDisputeAction;
use App\Modules\Match\Actions\ResolveHeadToHeadDisputeAction;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\GameMatch;
use App\Modules\Match\Models\HeadToHeadMatch;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Shared\Enums\DisputeResolution;
use App\Shared\Enums\DisputeStatus;
use App\Shared\Enums\HeadToHeadDisputeResolution;
use App\Shared\Enums\HeadToHeadMatchStatus;
use App\Shared\Enums\MatchStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\WithPagination;

class MatchAdmin extends AdminComponent
{
    use WithPagination;

    public function boot(): void
    {
        parent::boot();
        abort_unless($this->actor()->can('matches.view'), 403);
    }

    // Filters
    public string $search = '';

    public string $statusFilter = '';

    public string $gameFilter = '';

    public bool $disputeFilter = false;

    public int $perPage = 15;

    // Modal state
    public bool $showDetailModal = false;

    public bool $showOverrideModal = false;

    public bool $showDisputeModal = false;

    public bool $showH2HDisputeModal = false;

    // Selection
    public ?int $selectedMatchId = null;

    public ?int $selectedDisputeId = null;

    public ?int $selectedH2HMatchId = null;

    // Forms
    public ?int $winnerRegistrationId = null;

    public string $resolution = '';

    public string $complianceUserId = '';

    public int $complianceBanDays = 7;

    public string $complianceBanReason = '';

    public string $balancePenalty = '0.00';

    public string $h2hResolution = '';

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        if (request()->query('filter') === 'disputes') {
            $this->disputeFilter = true;
        }

        $matchId = request()->integer('match');
        if ($matchId > 0 && GameMatch::query()->whereKey($matchId)->exists()) {
            $this->selectMatch($matchId);
        }

        $headToHeadMatchId = request()->integer('h2h_match');
        if ($headToHeadMatchId > 0 && HeadToHeadMatch::query()->whereKey($headToHeadMatchId)->exists()) {
            $this->openH2HDisputeModal($headToHeadMatchId);
        }
    }

    // ─── Reset page on filter changes ────────────────────────────────────────

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingGameFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDisputeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    // ─── Modal openers ────────────────────────────────────────────────────────

    public function selectMatch(int $id): void
    {
        $this->selectedMatchId = $id;
        $this->winnerRegistrationId = null;
        $this->showDetailModal = true;
    }

    public function closeDetailModal(): void
    {
        $this->showDetailModal = false;
        $this->showOverrideModal = false;
        $this->selectedMatchId = null; // free the heavy query on next render
    }

    public function openOverrideModal(int $id): void
    {
        $dispute = MatchDispute::query()->where('match_id', $id)
            ->whereIn('status', ['open', 'under_review'])->first();
        if ($dispute !== null) {
            $this->showOverrideModal = false;
            $this->openDisputeModal($dispute->id);

            return;
        }
        $this->selectedMatchId = $id;
        $match = GameMatch::select(['id', 'winner_registration_id', 'player_a_registration_id'])
            ->findOrFail($id);
        $this->winnerRegistrationId = (int) ($match->winner_registration_id ?? $match->player_a_registration_id);
        $this->showOverrideModal = true;
    }

    public function openDisputeModal(int $disputeId): void
    {
        $this->selectedDisputeId = $disputeId;
        $this->resolution = '';
        $this->resetComplianceBanForm();
        $this->showDisputeModal = true;
    }

    public function closeDisputeModal(): void
    {
        $this->showDisputeModal = false;
        $this->selectedDisputeId = null; // free the query on next render
        $this->resetComplianceBanForm();
    }

    public function openH2HDisputeModal(int $matchId): void
    {
        $this->selectedH2HMatchId = $matchId;
        $this->h2hResolution = '';
        $this->showH2HDisputeModal = true;
    }

    public function closeH2HDisputeModal(): void
    {
        $this->showH2HDisputeModal = false;
        $this->selectedH2HMatchId = null;
    }

    // ─── Actions ─────────────────────────────────────────────────────────────

    public function overrideResult(OverrideMatchResultAction $action): void
    {
        $this->validate(['winnerRegistrationId' => 'required|integer']);

        $match = GameMatch::findOrFail($this->selectedMatchId);

        $actor = Auth::user();
        if (! $actor || ! $actor->can('submitResult', $match)) {
            abort(403);
        }

        try {
            $action->execute($match, (int) $this->winnerRegistrationId, $actor);

            session()->flash('success', 'Match result overridden and advanced successfully.');
            $this->closeDetailModal();
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to override the match result.'));
        }
    }

    public function resolveDispute(ResolveDisputeAction $resolver, ApplyComplianceBlockAction $blocker, IssueDisputeStrikeAction $strikes): void
    {
        $this->resetErrorBag();
        $this->validate([
            'selectedDisputeId' => 'required|integer|exists:match_disputes,id',
            'resolution' => 'required|string|in:player_a,player_b,rematch,draw',
            'complianceUserId' => [Rule::requiredIf((float) $this->balancePenalty > 0), 'nullable', 'integer'],
            'complianceBanDays' => 'required_with:complianceUserId|integer|min:1|max:3650',
            'complianceBanReason' => 'required_with:complianceUserId|nullable|string|min:10|max:1000',
            'balancePenalty' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
        ], [
            'resolution.required' => __('Select a match outcome before submitting the ruling.'),
            'selectedDisputeId.required' => __('Select a dispute before submitting the ruling.'),
            'complianceUserId.required' => __('Select the player receiving the penalty.'),
            'complianceBanReason.required_with' => __('Explain the evidence supporting this penalty.'),
        ]);

        $dispute = MatchDispute::query()
            ->with(['match.tournament', 'match.playerARegistration.user', 'match.playerBRegistration.user'])
            ->findOrFail($this->selectedDisputeId);
        $resolutionEnum = DisputeResolution::from($this->resolution);
        /** @var User|null $actor */
        $actor = Auth::user();

        abort_unless($actor !== null, 403);

        try {
            DB::transaction(function () use ($resolver, $blocker, $strikes, $dispute, $actor, $resolutionEnum): void {
                $resolver->execute($dispute, $actor, $resolutionEnum);

                $latestAi = DisputeAiAnalysis::query()
                    ->where('match_dispute_id', $dispute->id)
                    ->where('status', DisputeAiAnalysis::STATUS_COMPLETED)
                    ->orderByDesc('analysis_version')
                    ->first();

                if ($latestAi instanceof DisputeAiAnalysis && $latestAi->suggested_resolution !== DisputeAiAnalysis::SUGGESTED_NEEDS_HUMAN) {
                    $agreed = match ($latestAi->suggested_resolution) {
                        DisputeAiAnalysis::SUGGESTED_PLAYER_A => $resolutionEnum === DisputeResolution::PLAYER_A,
                        DisputeAiAnalysis::SUGGESTED_PLAYER_B => $resolutionEnum === DisputeResolution::PLAYER_B,
                        DisputeAiAnalysis::SUGGESTED_REMATCH => in_array($resolutionEnum, [DisputeResolution::REMATCH, DisputeResolution::DRAW], true),
                        default => false,
                    };
                    $latestAi->forceFill(['admin_agreed' => $agreed])->save();
                }

                if ($this->complianceUserId !== '') {
                    $participantUsers = collect([
                        $dispute->match->playerARegistration?->user,
                        $dispute->match->playerBRegistration?->user,
                    ])->filter();
                    /** @var User|null $target */
                    $target = $participantUsers->firstWhere('id', (int) $this->complianceUserId);

                    if (! $target) {
                        throw new \LogicException('The compliance block target must be a participant in this match.');
                    }

                    $reason = sprintf(
                        'False match proof (match %s, dispute #%d): %s',
                        $dispute->match->uuid,
                        $dispute->id,
                        trim($this->complianceBanReason)
                    );
                    if ((int) $dispute->match->tournament->workflow_version === 2) {
                        $strikes->execute($dispute, $target, $actor, $reason, $this->balancePenalty ?: '0.00');
                    } else {
                        $blocker->execute($target, $actor, 'fraud', $reason, now()->addDays($this->complianceBanDays));
                    }
                }
            });
            $successMessage = $this->complianceUserId !== ''
                ? ((int) $dispute->match->tournament->workflow_version === 2
                    ? 'Dispute resolved and dishonest-result strike recorded.'
                    : 'Dispute resolved and timed compliance block applied.')
                : 'Dispute resolved successfully.';
            session()->flash('success', $successMessage);
            $this->dispatch('dispute-ruling-saved', message: $successMessage);
            $this->closeDisputeModal();
            $this->closeDetailModal();
        } catch (\Exception $e) {
            $this->addError('disputeResolution', $e instanceof \LogicException
                ? $e->getMessage()
                : $this->safeError($e, 'Unable to resolve the match dispute.'));
        }
    }

    public function rerunAiAnalysis(int $disputeId, AiDisputeSettings $aiSettings, DispatchAiDisputeAnalysisAction $dispatcher): void
    {
        abort_unless($this->actor()->hasAnyRole(['ADMIN', 'SUPER_ADMIN']), 403);

        if (! $aiSettings->isConfigured()) {
            session()->flash('error', __('AI provider API key is not configured. Configure it in System Settings → AI & API management.'));

            return;
        }

        $dispute = MatchDispute::query()->with('latestAiAnalysis')->findOrFail($disputeId);
        if ($dispute->status === DisputeStatus::RESOLVED) {
            session()->flash('error', __('Cannot analyze an already resolved dispute.'));

            return;
        }

        if ($dispute->latestAiAnalysis?->isInProgress()) {
            session()->flash('success', __('AI dispute analysis is already running.'));

            return;
        }

        $runs = DisputeAiAnalysis::query()->where('match_dispute_id', $dispute->id)->count();
        if ($runs >= $aiSettings->maxRunsPerDispute()) {
            session()->flash('error', __('Maximum AI analysis runs reached for this dispute.'));

            return;
        }

        $analysis = $dispatcher->execute($dispute->id, true);
        if ($analysis === null) {
            session()->flash('error', __('Unable to queue AI dispute analysis right now.'));

            return;
        }

        session()->flash('success', __('AI dispute analysis started. Status updates automatically in real time.'));
    }

    private function resetComplianceBanForm(): void
    {
        $this->complianceUserId = '';
        $this->complianceBanDays = 7;
        $this->complianceBanReason = '';
        $this->balancePenalty = '0.00';
    }

    public function resolveH2HDispute(ResolveHeadToHeadDisputeAction $resolver): void
    {
        $this->validate(['h2hResolution' => 'required|string|in:player_a,player_b,refund']);

        if (! $this->selectedH2HMatchId) {
            return;
        }

        $match = HeadToHeadMatch::query()->findOrFail($this->selectedH2HMatchId);
        $actor = Auth::user();

        if (! $actor) {
            return;
        }

        try {
            $resolver->execute($match, $actor, HeadToHeadDisputeResolution::from($this->h2hResolution));
            session()->flash('success', 'Head-to-head dispute resolved successfully.');
            $this->closeH2HDisputeModal();
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to resolve the head-to-head dispute.'));
        }
    }

    // ─── Computed properties (only run when modal is open) ───────────────────

    /**
     * Load the selected match with full relations — only when detail modal is open.
     * Cached per request via #[Computed].
     */
    #[Computed]
    public function selectedMatch(): ?GameMatch
    {
        if (! $this->showDetailModal || ! $this->selectedMatchId) {
            return null;
        }

        $match = GameMatch::with([
            'tournament.game.translations',
            'playerARegistration.user',
            'playerBRegistration.user',
            'winnerRegistration.user',
            'round',
            'disputes.openedBy',
            'disputes.evidence.uploadedBy',
            'disputes.latestAiAnalysis',
        ])->find($this->selectedMatchId);
        $match?->disputes->each(fn (MatchDispute $dispute) => $dispute->setRelation('match', $match));

        return $match;
    }

    /**
     * Load the selected dispute for the resolve modal — only when that modal is open.
     * Cached per request via #[Computed].
     */
    #[Computed]
    public function selectedDispute(): ?MatchDispute
    {
        if (! $this->showDisputeModal || ! $this->selectedDisputeId) {
            return null;
        }

        return MatchDispute::with([
            'match.tournament',
            'match.playerARegistration.user' => fn ($query) => $query->withCount('disputeStrikes'),
            'match.playerBRegistration.user' => fn ($query) => $query->withCount('disputeStrikes'),
            'openedBy',
            'evidence.uploadedBy',
            'latestAiAnalysis',
        ])->find($this->selectedDisputeId);
    }

    #[Computed]
    public function selectedH2HMatch(): ?HeadToHeadMatch
    {
        if (! $this->showH2HDisputeModal || ! $this->selectedH2HMatchId) {
            return null;
        }

        return HeadToHeadMatch::with([
            'creator',
            'opponent',
            'winner',
            'resultSubmitter',
            'disputer',
            'disputeResolver',
            'game.translations',
            'platform',
        ])->find($this->selectedH2HMatchId);
    }

    // ─── Render ───────────────────────────────────────────────────────────────

    public function render()
    {
        // Only eager-load 'disputes.latestAiAnalysis' on the list when dispute badges or actions need it
        $with = ['tournament.game.translations', 'playerARegistration.user', 'playerBRegistration.user', 'winnerRegistration.user'];
        if ($this->disputeFilter || ! $this->statusFilter || $this->statusFilter === MatchStatus::DISPUTED->value) {
            // include disputes + latest AI review for queue badges and quick-action gavel button in rows
            $with[] = 'disputes.latestAiAnalysis';
        }

        $query = GameMatch::query()
            ->with($with)
            ->orderBy('updated_at', 'desc');

        if ($this->search) {
            $search = $this->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('tournament', fn ($tq) => $tq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('playerARegistration.user', fn ($uq) => $uq->where('username', 'like', "%{$search}%"))
                    ->orWhereHas('playerBRegistration.user', fn ($uq) => $uq->where('username', 'like', "%{$search}%"));
            });
        }

        if ($this->gameFilter) {
            $query->whereHas('tournament', fn ($q) => $q->where('game_id', $this->gameFilter));
        }

        if ($this->disputeFilter) {
            $query->where('status', MatchStatus::DISPUTED->value);
        } elseif ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        $matches = $query->paginate($this->perPage);
        $games = Game::with('translations')->orderBy('slug')->get();
        $h2hDisputes = HeadToHeadMatch::query()
            ->with(['creator', 'opponent', 'winner', 'resultSubmitter', 'disputer', 'game.translations', 'platform'])
            ->where('status', HeadToHeadMatchStatus::DISPUTED)
            ->latest('updated_at')
            ->take(10)
            ->get();

        $hasPendingAiReviews = $matches->getCollection()->contains(function (GameMatch $match): bool {
            if (! $match->relationLoaded('disputes')) {
                return false;
            }

            return $match->disputes->contains(
                fn (MatchDispute $dispute): bool => (bool) $dispute->latestAiAnalysis?->isInProgress()
            );
        });

        if (! $hasPendingAiReviews && $this->showDetailModal) {
            $selectedMatch = $this->selectedMatch();
            if ($selectedMatch !== null) {
                $hasPendingAiReviews = $selectedMatch->disputes->contains(
                    fn (MatchDispute $dispute): bool => (bool) $dispute->latestAiAnalysis?->isInProgress()
                );
            }
        }

        if (! $hasPendingAiReviews && $this->showDisputeModal) {
            $selectedDispute = $this->selectedDispute();
            if ($selectedDispute !== null) {
                $hasPendingAiReviews = (bool) $selectedDispute->latestAiAnalysis?->isInProgress();
            }
        }

        $aiSettings = app(AiDisputeSettings::class);
        $aiAutoTriggerDisabled = $aiSettings->isConfigured() && ! $aiSettings->enabled();

        return view('livewire.admin.match-admin', [
            'matches' => $matches,
            'games' => $games,
            'h2hDisputes' => $h2hDisputes,
            'hasPendingAiReviews' => $hasPendingAiReviews,
            'aiAutoTriggerDisabled' => $aiAutoTriggerDisabled,
        ])->layout('components.layouts.admin', [
            'admin_title' => 'Match & Dispute Control',
        ]);
    }
}
