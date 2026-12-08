<?php

declare(strict_types=1);

namespace App\Livewire\Match;

use App\Livewire\Concerns\HandlesUserFacingErrors;
use App\Modules\Community\Models\ContactInquiry;
use App\Modules\Identity\Models\PlayerDisputeStrike;
use App\Modules\Identity\Models\User;
use App\Modules\Match\Actions\AutoForfeitAction;
use App\Modules\Match\Actions\ConfirmMatchResultAction;
use App\Modules\Match\Actions\CreatePlayStrategyMatchGameAction;
use App\Modules\Match\Actions\OpenDisputeAction;
use App\Modules\Match\Actions\OverrideMatchResultAction;
use App\Modules\Match\Actions\ProcessDisputeResubmissionTimeoutAction;
use App\Modules\Match\Actions\ResolveV2ResultTimeoutAction;
use App\Modules\Match\Actions\SubmitEvidenceAction;
use App\Modules\Match\Actions\SubmitMatchResultAction;
use App\Modules\Match\Actions\SubmitV2MatchResultAction;
use App\Modules\Match\Actions\SyncPlayStrategyMatchResultAction;
use App\Modules\Match\Actions\VoteForRematchAction;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\ExternalMatchGame;
use App\Modules\Match\Models\GameMatch;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Match\Services\MatchReadinessService;
use App\Modules\Match\Support\DisputeRulingMessage;
use App\Shared\Enums\DisputeStatus;
use App\Shared\Enums\MatchOutcome;
use App\Shared\Enums\MatchStatus;
use App\Shared\Exceptions\InvalidStateTransitionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;

class MatchDetail extends Component
{
    use HandlesUserFacingErrors;
    use WithFileUploads;

    public string $uuid;

    public bool $embedded = false;

    public ?int $winnerRegistrationId = null;

    public string $resultOutcome = '';

    public string $notes = '';

    public string $disputeReason = '';

    public ?TemporaryUploadedFile $evidenceFile = null;

    public ?TemporaryUploadedFile $submissionProof = null;

    public string $lobbyCode = '';

    public string $lobbyPassword = '';

    public string $serverRegion = '';

    public string $lobbyInstructions = '';

    public bool $showMatchReportModal = false;

    public string $matchReportType = 'ruling_appeal';

    public string $matchReportMessage = '';

    public function confirmResult(ConfirmMatchResultAction $action)
    {
        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['playerARegistration', 'playerBRegistration', 'resultSubmissions'])
            ->firstOrFail();

        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to confirm a result.');

            return;
        }

        try {
            $action->execute($match, (int) Auth::id());
            session()->flash('message', 'Match result confirmed! The match is now complete.');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to confirm the match result.'));
        }
    }

    public function adminCompleteMatch(int $winnerId, OverrideMatchResultAction $action)
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $user->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER'])) {
            return;
        }

        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();

        try {
            $action->execute($match, $winnerId, $user);
            session()->flash('message', 'Match finalized by administrator.');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to finalize the match result.'));
        }
    }

    public function pollPlayStrategyResult(SyncPlayStrategyMatchResultAction $sync): void
    {
        if (! Auth::check()) {
            return;
        }

        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['tournament.game', 'externalGames', 'playerARegistration', 'playerBRegistration'])
            ->first();

        if ($match === null || ! $match->isProviderManaged()) {
            return;
        }

        if (! in_array($match->status, [MatchStatus::READY, MatchStatus::IN_PROGRESS], true)) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $isAllowed = $user->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER'])
            || $match->playerARegistration?->includesUser($user->id)
            || $match->playerBRegistration?->includesUser($user->id);

        if (! $isAllowed) {
            return;
        }

        $externalGame = $match->activeExternalGame();
        if ($externalGame === null || $externalGame->status !== ExternalMatchGame::STATUS_CREATED) {
            return;
        }

        // Coordinate polling across both participants' browsers so PlayStrategy is queried at most once every 10s.
        if (! Cache::add("playstrategy:live-poll:{$externalGame->id}", true, now()->addSeconds(10))) {
            return;
        }

        $sync->execute($externalGame->id);
    }

    public function syncPlayStrategyResult(SyncPlayStrategyMatchResultAction $sync): void
    {
        if (! Auth::check()) {
            return;
        }

        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['tournament.game', 'externalGames', 'playerARegistration', 'playerBRegistration'])
            ->firstOrFail();

        /** @var User $user */
        $user = Auth::user();
        $isAllowed = $user->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER'])
            || $match->playerARegistration?->includesUser($user->id)
            || $match->playerBRegistration?->includesUser($user->id);

        if (! $isAllowed) {
            return;
        }

        $externalGame = $match->activeExternalGame();
        if ($externalGame === null) {
            session()->flash('error', __('PlayStrategy board is still being prepared.'));

            return;
        }

        $sync->execute($externalGame->id);
        session()->flash('message', __('PlayStrategy match status refreshed.'));
    }

    public function adminCreatePlayStrategyGame(CreatePlayStrategyMatchGameAction $create): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user?->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER'])) {
            abort(403);
        }

        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
        $create->execute((int) $match->id, max(1, (int) ($match->active_attempt_number ?? 1)));
        session()->flash('message', __('PlayStrategy game creation check completed.'));
    }

    public function mount(string $uuid, bool $embedded = false): void
    {
        $this->uuid = $uuid;
        $this->embedded = $embedded;
        $match = GameMatch::query()->where('uuid', $uuid)->with('tournament:id,uuid,workflow_version')->firstOrFail([
            'id', 'uuid', 'tournament_id', 'lobby_code', 'lobby_password', 'server_region', 'lobby_instructions',
        ]);
        abort_if((int) $match->tournament->workflow_version === 2 && ! config('features.tournament_v2.enabled'), 404);
        if (! $this->embedded && (int) $match->tournament->workflow_version === 2) {
            $tournamentUrl = route('tournaments.view', ['uuid' => $match->tournament->uuid])
                .'?'.http_build_query([
                    'activeTab' => 'submit-results',
                    'match' => $match->uuid,
                ]);
            $this->redirect($tournamentUrl, navigate: true);

            return;
        }
        $this->lobbyCode = (string) ($match->lobby_code ?? '');
        $this->lobbyPassword = (string) ($match->lobby_password ?? '');
        $this->serverRegion = (string) ($match->server_region ?? '');
        $this->lobbyInstructions = (string) ($match->lobby_instructions ?? '');
    }

    public function markReady(MatchReadinessService $readiness): void
    {
        if (! Auth::check()) {
            return;
        }

        try {
            $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
            $readiness->markReady($match, (int) Auth::id());
            session()->flash('message', 'You are ready. We will notify you when the match starts.');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to update your ready status.'));
        }
    }

    public function refreshMatchStatus(MatchReadinessService $readiness): void
    {
        if (! Auth::check()) {
            return;
        }

        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['playerARegistration', 'playerBRegistration'])
            ->first();

        if ($match === null || (
            ! $match->playerARegistration?->includesUser((int) Auth::id())
            && ! $match->playerBRegistration?->includesUser((int) Auth::id())
        )) {
            return;
        }

        if ($match->status === MatchStatus::READY) {
            $readiness->reconcile($match);
        }
    }

    public function reportOpponentNotHere(MatchReadinessService $readiness): void
    {
        if (! Auth::check()) {
            return;
        }

        try {
            $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
            $readiness->reportOpponentAbsent($match, (int) Auth::id());
            session()->flash('message', 'Extra Wait Time started. Your opponent has been notified.');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to report the absent opponent.'));
        }
    }

    public function saveMatchRoomDetails(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user?->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER'])) {
            abort(403);
        }

        $data = $this->validate([
            'lobbyCode' => 'nullable|string|max:191',
            'lobbyPassword' => 'nullable|string|max:191',
            'serverRegion' => 'nullable|string|max:64',
            'lobbyInstructions' => 'nullable|string|max:2000',
        ]);

        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
        $match->update([
            'lobby_code' => trim($data['lobbyCode']) ?: null,
            'lobby_password' => trim($data['lobbyPassword']) ?: null,
            'server_region' => trim($data['serverRegion']) ?: null,
            'lobby_instructions' => trim($data['lobbyInstructions']) ?: null,
        ]);
        session()->flash('message', 'Match Room details saved.');
    }

    public function submitResult(SubmitMatchResultAction $action, SubmitV2MatchResultAction $v2Action)
    {
        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['playerARegistration', 'playerBRegistration', 'tournament'])
            ->firstOrFail();

        /** @var User $user */
        $user = Auth::user();
        if (! Auth::check() || ! $user->can('submitResult', $match)) {
            session()->flash('error', 'You are not authorized to submit results for this match.');

            return;
        }

        if ((int) $match->tournament->workflow_version === 2) {
            $this->validate([
                'resultOutcome' => ['required', 'in:win,loss,draw'],
                'notes' => ['nullable', 'string', 'max:500'],
                'submissionProof' => ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
            ]);
            try {
                $v2Action->execute(
                    $match,
                    (int) Auth::id(),
                    MatchOutcome::from($this->resultOutcome),
                    $this->notes,
                    $this->submissionProof,
                );
                $updatedMatch = $match->fresh();
                $responseMinutes = max(1, (int) ($updatedMatch->tournament->waiting_result_time ?: 5));
                session()->flash('message', match ($updatedMatch->status) {
                    MatchStatus::DISPUTED => 'Conflicting results were reported. You may submit an optional reason or screenshot for admin review.',
                    MatchStatus::COMPLETED => 'Both results agree. The match is complete.',
                    default => "Result submitted. Your opponent has {$responseMinutes} minutes from the first submission to respond.",
                });
                $this->reset(['resultOutcome', 'notes', 'submissionProof']);
            } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
                session()->flash('error', $e->getMessage());
            } catch (\Exception $e) {
                session()->flash('error', $this->safeError($e, 'Unable to submit the match result.'));
            }

            return;
        }

        if ($match->status !== MatchStatus::IN_PROGRESS) {
            session()->flash('error', 'This match is still in the ready-up phase. Results can be submitted once the match is in progress.');

            return;
        }

        $this->validate([
            'winnerRegistrationId' => ['required', 'integer', 'in:'.$match->player_a_registration_id.','.$match->player_b_registration_id],
            'notes' => ['nullable', 'string', 'max:500'],
            'submissionProof' => ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
        ]);

        try {
            $action->execute(
                $match,
                (int) Auth::id(),
                (int) $this->winnerRegistrationId,
                $this->notes,
                $this->submissionProof
            );
            session()->flash('message', 'Result submitted successfully!');
            $this->reset(['winnerRegistrationId', 'notes', 'submissionProof']);
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to submit the match result.'));
        }
    }

    public function openDispute(OpenDisputeAction $action, SubmitEvidenceAction $evidenceAction)
    {
        // Retained for the legacy V1 dispute flow; V2 disputes are opened
        // automatically when the two submitted outcomes conflict.
        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();

        /** @var User $user */
        $user = Auth::user();
        if (! Auth::check() || ! $user->can('dispute', $match)) {
            session()->flash('error', 'You are not authorized to open a dispute for this match.');

            return;
        }

        $this->validate([
            'disputeReason' => 'nullable|string|max:1000',
            'evidenceFile' => ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
        ]);

        try {
            $dispute = $action->execute($match, (int) Auth::id(), $this->disputeReason);

            if ($this->evidenceFile) {
                $evidenceAction->execute($dispute, (int) Auth::id(), $this->evidenceFile);
            }

            session()->flash('message', $this->evidenceFile
                ? 'Dispute and proof submitted successfully.'
                : 'Dispute opened successfully. You may add proof below.');
            $this->reset(['disputeReason', 'evidenceFile']);
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to open the match dispute.'));
        }
    }

    public function voteForRematch(VoteForRematchAction $action): void
    {
        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to request a rematch.');

            return;
        }
        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
        try {
            $rematch = $action->execute($match, (int) Auth::id());
            session()->flash('message', $rematch ? 'Rematch agreed! A new match is ready.' : 'Rematch requested. Waiting for your opponent to agree.');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to request a rematch.'));
        }
    }

    public function submitEvidence(SubmitEvidenceAction $action)
    {
        $match = GameMatch::query()->where('uuid', $this->uuid)->firstOrFail();
        $dispute = $match->disputes()->where('status', '!=', DisputeStatus::RESOLVED->value)->first();

        if (! $dispute) {
            session()->flash('error', 'No active dispute found for this match.');

            return;
        }

        if (! Auth::check()) {
            session()->flash('error', 'You are not authorized to submit evidence.');

            return;
        }

        if (! $match->playerARegistration?->includesUser((int) Auth::id()) && ! $match->playerBRegistration?->includesUser((int) Auth::id())) {
            session()->flash('error', 'You are not authorized to submit evidence.');

            return;
        }

        $this->validate([
            'evidenceFile' => ['required', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
        ]);

        try {
            $action->execute($dispute, (int) Auth::id(), $this->evidenceFile);
            $latestAi = $dispute->latestAiAnalysis()->first();
            $waitingOnOpponentResubmission = $latestAi instanceof DisputeAiAnalysis
                && $latestAi->hasPendingResubmission()
                && $latestAi->resubmission_deadline_at?->isFuture();

            session()->flash('message', match (true) {
                $waitingOnOpponentResubmission => __('Evidence uploaded! Waiting for your opponent to submit before automated review begins.'),
                app(AiDisputeSettings::class)->isActive() => __('Evidence uploaded successfully! Your screenshot is now under automated review.'),
                default => __('Evidence uploaded successfully! The tournament admins will review it.'),
            });
            $this->reset('evidenceFile');
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            session()->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            session()->flash('error', $this->safeError($e, 'Unable to upload match evidence.'));
        }
    }

    public function submitDisputeStatement(SubmitEvidenceAction $action): void
    {
        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to submit dispute details.');

            return;
        }

        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['playerARegistration', 'playerBRegistration'])
            ->firstOrFail();

        if ($match->status !== MatchStatus::DISPUTED || ! in_array($match->resolution_reason, ['conflicting_submissions', 'unconfirmed_result_timeout', 'playstrategy_admin_review'], true)) {
            session()->flash('error', 'There is no result conflict to explain.');

            return;
        }

        $dispute = $match->disputes()->where('status', '!=', DisputeStatus::RESOLVED->value)->first();
        if ($dispute === null) {
            session()->flash('error', 'There is no active dispute for this match.');

            return;
        }

        $this->validate([
            'disputeReason' => ['nullable', 'string', 'max:2000'],
            'evidenceFile' => ['required', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'],
        ], [
            'evidenceFile.required' => __('Please upload a screenshot before submitting your dispute.'),
        ]);

        try {
            $reason = trim((string) $this->disputeReason);
            if ($reason !== '' && mb_strlen($reason) < 10) {
                $this->addError('disputeReason', 'If you provide a reason, it must be at least 10 characters.');

                return;
            }

            $action->execute($dispute, (int) Auth::id(), $this->evidenceFile, $reason !== '' ? $reason : null);
            $this->reset(['disputeReason', 'evidenceFile']);
            $latestAi = $dispute->latestAiAnalysis()->first();
            $waitingOnOpponentResubmission = $latestAi instanceof DisputeAiAnalysis
                && $latestAi->hasPendingResubmission()
                && $latestAi->resubmission_deadline_at?->isFuture();

            session()->flash('message', match (true) {
                $waitingOnOpponentResubmission => __('Your screenshot was submitted. Waiting for your opponent to submit before automated review begins.'),
                app(AiDisputeSettings::class)->isActive() => __('Your dispute response was submitted and is now under automated review.'),
                default => __('Your dispute response was submitted for admin review.'),
            });
        } catch (InvalidArgumentException|InvalidStateTransitionException|LogicException $e) {
            $this->addError('evidenceFile', $e->getMessage());
        } catch (\Exception $e) {
            $this->addError('evidenceFile', $this->safeError($e, 'Unable to submit your dispute details.'));
        }
    }

    public function openMatchReportModal(): void
    {
        if (! Auth::check()) {
            return;
        }

        $this->resetValidation(['matchReportType', 'matchReportMessage']);
        $this->matchReportType = 'ruling_appeal';
        $this->matchReportMessage = '';
        $this->showMatchReportModal = true;
    }

    public function submitMatchReport(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with(['tournament', 'round', 'playerARegistration.user', 'playerBRegistration.user', 'winnerRegistration.user'])
            ->firstOrFail();

        $isParticipant = $match->playerARegistration?->includesUser($user->id)
            || $match->playerBRegistration?->includesUser($user->id);

        if (! $isParticipant) {
            abort(403, 'Only match participants can submit a match report or feedback.');
        }

        if (! in_array($match->status, [MatchStatus::COMPLETED, MatchStatus::FORFEITED], true)) {
            session()->flash('error', __('Match reports and feedback are available once the match has a finalized result.'));

            return;
        }

        $this->validate([
            'matchReportType' => ['required', 'string', 'in:ruling_appeal,report_match,feedback'],
            'matchReportMessage' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'matchReportMessage.min' => __('Please provide at least 10 characters explaining your petition, report, or feedback.'),
        ]);

        $matchTag = "[Match #{$match->id}]";
        $alreadyReported = ContactInquiry::query()
            ->where('user_id', $user->id)
            ->where('category', 'tournament')
            ->where('subject', 'like', "%{$matchTag}%")
            ->exists();

        if ($alreadyReported) {
            $this->showMatchReportModal = false;
            session()->flash('error', __('You have already submitted a report or feedback for this match.'));

            return;
        }

        $typeLabel = match ($this->matchReportType) {
            'ruling_appeal' => 'Ruling Petition / Appeal',
            'report_match' => 'Match Report',
            default => 'Match Feedback',
        };

        $subject = mb_substr("{$matchTag} {$typeLabel} — {$match->tournament->display_name}", 0, 150);
        $winnerName = $match->winnerRegistration?->user?->username ?? 'None';
        $fullMessage = implode("\n", [
            "Type: {$typeLabel}",
            "Tournament: {$match->tournament->display_name} (UUID: {$match->tournament->uuid})",
            "Match: #{$match->id} (UUID: {$match->uuid}) · Round ".($match->round?->round_number ?? '—'),
            "Status: {$match->status->value} · Winner: {$winnerName} · Resolution: ".($match->resolution_reason ?: 'standard'),
            '',
            'Player Note:',
            trim($this->matchReportMessage),
        ]);

        $inquiry = ContactInquiry::query()->create([
            'uuid' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'name' => $user->profile?->display_name ?: $user->username,
            'email' => $user->email,
            'category' => 'tournament',
            'subject' => $subject,
            'message' => $fullMessage,
            'status' => 'new',
        ]);

        activity()
            ->causedBy($user)
            ->performedOn($match)
            ->event('match_report_submitted')
            ->withProperties([
                'contact_inquiry_id' => $inquiry->id,
                'report_type' => $this->matchReportType,
            ])
            ->log('Player submitted post-match report or ruling petition');

        $this->showMatchReportModal = false;
        $this->matchReportMessage = '';
        session()->flash('message', __('Your match report / feedback has been submitted for admin review.'));
    }

    public function render()
    {
        $match = GameMatch::query()
            ->where('uuid', $this->uuid)
            ->with([
                'round.matches:id,round_id',
                'playerARegistration.user.profile',
                'playerARegistration.user.progression',
                'playerARegistration.team',
                'playerARegistration.platform',
                'playerARegistration.rosterMembers',
                'playerARegistration.tournamentTeam.members.user:id,username',
                'playerBRegistration.user.profile',
                'playerBRegistration.user.progression',
                'playerBRegistration.team',
                'playerBRegistration.platform',
                'playerBRegistration.rosterMembers',
                'playerBRegistration.tournamentTeam.members.user:id,username',
                'tournament.game.translations',
                'tournament.platform',
                'winnerRegistration.user.profile',
                'resultSubmissions' => fn ($query) => $query
                    ->with('user:id,username')
                    ->orderByDesc('submitted_at'),
                'attempts.submissions',
                'disputes' => function ($q) {
                    $q->with(['evidence.uploadedBy:id,username', 'latestAiAnalysis']);
                },
                'rematchVotes',
            ])
            ->firstOrFail();

        // JIT Timeout Check
        if ((int) $match->tournament->workflow_version !== 2 && $match->isTimedOut()) {
            app(AutoForfeitAction::class)->execute($match);
            $match->refresh();
        }

        // The queued timeout remains the primary resolver, but an expired V2
        // response window must also self-heal when either participant returns.
        // This prevents a match from staying stuck if a worker was unavailable.
        if ((int) $match->tournament->workflow_version === 2
            && $match->status === MatchStatus::WAITING_FOR_CONFIRMATION) {
            $timeoutAttempt = $match->attempts->firstWhere('attempt_number', $match->active_attempt_number);
            if ($timeoutAttempt?->result_deadline_at?->isPast()
                && app(ResolveV2ResultTimeoutAction::class)->execute((int) $timeoutAttempt->id)) {
                $match->refresh();
            }
        }

        // JIT self-heal for an expired 5-minute dispute resubmission window if a worker was delayed.
        $preActiveDispute = $match->disputes->first(fn ($dispute) => $dispute->status !== DisputeStatus::RESOLVED);
        $preLatestAi = $preActiveDispute?->latestAiAnalysis;
        if (
            $preActiveDispute !== null
            && $preLatestAi instanceof DisputeAiAnalysis
            && $preLatestAi->hasPendingResubmission()
            && $preLatestAi->resubmission_deadline_at !== null
            && $preLatestAi->resubmission_deadline_at->isPast()
            && app(ProcessDisputeResubmissionTimeoutAction::class)->execute((int) $preActiveDispute->id, (int) $preLatestAi->id)
        ) {
            $match->refresh();
            $match->load([
                'disputes' => function ($q) {
                    $q->with(['evidence.uploadedBy:id,username', 'latestAiAnalysis']);
                },
            ]);
        }

        /** @var User|null $user */
        $user = Auth::user();
        $isParticipant = $user && (
            $match->playerARegistration?->includesUser($user->id)
            || $match->playerBRegistration?->includesUser($user->id)
        );
        $viewerRegistration = $user && $match->playerARegistration?->includesUser($user->id)
            ? $match->playerARegistration
            : ($user && $match->playerBRegistration?->includesUser($user->id) ? $match->playerBRegistration : null);
        $isDefeated = $viewerRegistration !== null
            && in_array($match->status, [MatchStatus::COMPLETED, MatchStatus::FORFEITED], true)
            && $match->winner_registration_id !== null
            && (int) $match->winner_registration_id !== (int) $viewerRegistration->id;
        $defeatMessage = null;
        if ($isDefeated && $viewerRegistration !== null) {
            $responseMinutes = max(1, (int) ($match->tournament->waiting_result_time ?: 5));
            $hasDishonestyStrike = PlayerDisputeStrike::query()
                ->where('match_id', $match->id)
                ->where('user_id', $user->id)
                ->exists();
            $defeatMessage = match (true) {
                $match->resolution_reason === 'confirmed_submissions' => 'You lost because both submitted results confirmed your opponent as the winner.',
                $match->resolution_reason === 'opponent_submission_timeout' => "You lost because you did not report your result within {$responseMinutes} minutes after your opponent submitted.",
                $match->resolution_reason === 'admin_resolution' && $hasDishonestyStrike => 'You lost after an admin confirmed dishonest result information or evidence during the dispute review.',
                $match->resolution_reason === 'admin_resolution' => 'You lost after an admin resolved the dispute in your opponent\'s favor.',
                $match->resolution_reason === 'ai_auto_resolution' => 'You lost after evidence review confirmed your opponent as the winner.',
                default => 'You lost because your opponent was confirmed as the winner of this match.',
            };
        }

        $activeDispute = $match->disputes->first(fn ($dispute) => $dispute->status !== DisputeStatus::RESOLVED);
        $latestDispute = $match->disputes->sortByDesc('id')->first();
        $rulingMessage = $activeDispute === null && $latestDispute?->status === DisputeStatus::RESOLVED
            && in_array($match->resolution_reason, ['admin_resolution', 'admin_draw_rematch', 'admin_rematch'], true)
            ? DisputeRulingMessage::for($latestDispute)
            : null;
        $activeAttempt = $match->attempts->firstWhere('attempt_number', $match->active_attempt_number);
        $opponentRegistrationId = $viewerRegistration !== null
            ? ((int) $match->player_a_registration_id === (int) $viewerRegistration->id
                ? $match->playerBRegistration?->id
                : $match->playerARegistration?->id)
            : null;
        $opponentSubmissionOutcome = $opponentRegistrationId !== null
            ? $activeAttempt?->submissions?->firstWhere('registration_id', $opponentRegistrationId)?->outcome
            : null;
        $viewerSide = $viewerRegistration !== null
            ? ((int) $match->player_a_registration_id === (int) $viewerRegistration->id
                ? DisputeAiAnalysis::SIDE_PLAYER_A
                : ((int) $match->player_b_registration_id === (int) $viewerRegistration->id
                    ? DisputeAiAnalysis::SIDE_PLAYER_B
                    : null))
            : null;
        $viewerEvidenceCount = ($activeDispute !== null && $viewerRegistration !== null)
            ? $activeDispute->evidence->filter(fn ($ev) => $viewerRegistration->includesUser((int) $ev->uploaded_by))->count()
            : 0;
        $hasSubmittedDisputeEvidence = $viewerEvidenceCount > 0;
        $canResubmitDisputeEvidence = $isParticipant
            && $activeDispute !== null
            && $viewerSide !== null
            && $viewerEvidenceCount === 1
            && ($activeDispute->latestAiAnalysis?->isResubmissionRequestedFor($viewerSide) ?? false)
            && ! ($activeDispute->latestAiAnalysis?->resubmission_deadline_at?->isPast() ?? false);
        $isResultConflict = $match->status === MatchStatus::DISPUTED
            && in_array($match->resolution_reason, ['conflicting_submissions', 'unconfirmed_result_timeout'], true);
        $disputeReviewStatus = $this->buildPlayerDisputeReviewStatus($activeDispute, $viewerSide, $viewerEvidenceCount);

        $latestSubmission = $match->resultSubmissions->first();
        $roundMatchIds = $match->round?->matches?->sortBy('id')->values()->pluck('id') ?? collect();
        $roundMatchIndex = $roundMatchIds->search((int) $match->id);
        $roundMatchNumber = $roundMatchIndex === false ? 1 : $roundMatchIndex + 1;
        $isSubmitter = $user && ((int) $match->tournament->workflow_version === 2
            ? $activeAttempt?->submissions->contains('submitted_by', $user->id)
            : $latestSubmission && $user->id === $latestSubmission->submitted_by);
        $submissionUnavailableMessage = null;
        if ((int) $match->tournament->workflow_version === 2 && $isParticipant) {
            $responseMinutes = max(1, (int) ($match->tournament->waiting_result_time ?: 5));
            $submissionUnavailableMessage = match (true) {
                $match->status === MatchStatus::COMPLETED && $match->resolution_reason === 'opponent_submission_timeout' => "Result submission is closed because the {$responseMinutes}-minute response deadline expired.",
                $match->status === MatchStatus::COMPLETED && $match->resolution_reason === 'admin_resolution' => 'Result submission is closed because an admin reviewed and resolved a dispute for this match.',
                $match->status === MatchStatus::COMPLETED && $match->resolution_reason === 'ai_auto_resolution' => 'Result submission is closed because the dispute review has been finalized for this match.',
                $match->status === MatchStatus::COMPLETED && $match->resolution_reason === 'confirmed_submissions' => 'Result submission is closed because both players submitted matching results.',
                in_array($match->status, [MatchStatus::IN_PROGRESS, MatchStatus::WAITING_FOR_CONFIRMATION], true) && $isSubmitter => 'Your result has already been submitted. Waiting for your opponent to report their result.',
                $activeAttempt?->result_deadline_at?->isPast() => 'Your response deadline has expired. Result submission is closed while the match is finalized.',
                $match->status === MatchStatus::DISPUTED && ($disputeReviewStatus['tone'] ?? null) === 'pending' => __('Result submission is closed while your dispute evidence is under automated review.'),
                $match->status === MatchStatus::DISPUTED && ($disputeReviewStatus['tone'] ?? null) === 'resubmit' => __('Your submitted screenshot failed verification. Please resubmit a valid screenshot below.'),
                $match->status === MatchStatus::DISPUTED => 'Result submission is closed while an admin reviews the dispute.',
                $match->status === MatchStatus::COMPLETED => 'Result submission is closed because this match has already been completed.',
                default => null,
            };
        }

        $isAdmin = Auth::check() && $user->hasAnyRole(['SUPER_ADMIN', 'ADMIN', 'MODERATOR', 'TOURNAMENT_ORGANIZER']);
        $layout = $isAdmin ? 'components.layouts.admin' : 'components.layouts.dashboard';

        $isProviderManaged = $match->isProviderManaged();
        $externalMatchGame = $isProviderManaged ? $match->activeExternalGame() : null;
        $hasSubmittedMatchReport = $isParticipant
            && $user !== null
            && in_array($match->status, [MatchStatus::COMPLETED, MatchStatus::FORFEITED], true)
            && ContactInquiry::query()
                ->where('user_id', $user->id)
                ->where('category', 'tournament')
                ->where('subject', 'like', "%[Match #{$match->id}]%")
                ->exists();

        $view = view('livewire.match.match-detail', [
            'match' => $match,
            'isParticipant' => $isParticipant,
            'isProviderManaged' => $isProviderManaged,
            'externalMatchGame' => $externalMatchGame,
            'isDefeated' => $isDefeated,
            'defeatMessage' => $defeatMessage,
            'isSubmitter' => $isSubmitter,
            'submissionUnavailableMessage' => $submissionUnavailableMessage,
            'isAdmin' => $isAdmin,
            'activeDispute' => $activeDispute,
            'disputeReviewStatus' => $disputeReviewStatus,
            'hasSubmittedDisputeEvidence' => $hasSubmittedDisputeEvidence,
            'canResubmitDisputeEvidence' => $canResubmitDisputeEvidence,
            'viewerEvidenceCount' => $viewerEvidenceCount,
            'hasSubmittedMatchReport' => $hasSubmittedMatchReport,
            'isResultConflict' => $isResultConflict,
            'activeAttempt' => $activeAttempt,
            'opponentSubmissionOutcome' => $opponentSubmissionOutcome,
            'roundMatchNumber' => $roundMatchNumber,
            'rulingMessage' => $rulingMessage,
        ]);

        return $this->embedded
            ? $view
            : $view->layout($layout, ['title' => 'Match Room | GamersRival', 'dashboard_title' => 'MATCH ROOM']);
    }

    /**
     * Player-safe dispute review status using neutral terminology without exposing "AI",
     * internal confidence scores, suggested winners, or raw red-flag codes.
     *
     * @return array{
     *     tone: 'pending'|'resubmit'|'waiting'|'escalated',
     *     badge: string,
     *     title: string,
     *     body: string,
     *     feedback?: string|null,
     *     warning?: string|null,
     *     can_resubmit?: bool,
     *     deadline_ms?: int|null,
     *     deadline_label?: string|null
     * }|null
     */
    private function buildPlayerDisputeReviewStatus(
        ?MatchDispute $activeDispute,
        ?string $viewerSide = null,
        int $viewerEvidenceCount = 0,
    ): ?array {
        if (! $activeDispute instanceof MatchDispute) {
            return null;
        }

        $evidenceCount = $activeDispute->evidence->count();
        $distinctUploadersCount = $activeDispute->evidence->pluck('uploaded_by')->unique()->count();
        $latestAi = $activeDispute->latestAiAnalysis;
        $latestEvidenceAt = $activeDispute->evidence->max('created_at');

        $isHoldingForResubmissionWindow = $latestAi instanceof DisputeAiAnalysis
            && $latestAi->hasPendingResubmission()
            && $latestAi->resubmission_deadline_at !== null
            && $latestAi->resubmission_deadline_at->isFuture();

        $isQueuedForReview = $evidenceCount > 0
            && ! $isHoldingForResubmissionWindow
            && app(AiDisputeSettings::class)->isActive()
            && ($latestAi === null || (int) $latestAi->evidence_count < $evidenceCount)
            && $latestEvidenceAt !== null
            && Carbon::parse($latestEvidenceAt)->greaterThan(now()->subMinutes(2));

        if ($isQueuedForReview || ($latestAi instanceof DisputeAiAnalysis && $latestAi->isInProgress())) {
            return [
                'tone' => 'pending',
                'badge' => __('Under Automated Review'),
                'title' => $viewerEvidenceCount >= 2
                    ? __('Under Automated Review — Reviewing resubmitted evidence…')
                    : __('Reviewing submitted evidence…'),
                'body' => __('Your submitted proof is currently being reviewed. Please wait a moment — this page updates automatically.'),
            ];
        }

        if ($latestAi instanceof DisputeAiAnalysis) {
            if ($latestAi->status === DisputeAiAnalysis::STATUS_COMPLETED) {
                $blockedReason = (string) ($latestAi->auto_resolve_blocked_reason ?? '');
                $deadlineMs = $latestAi->resubmission_deadline_at?->isFuture()
                    ? (int) $latestAi->resubmission_deadline_at->getTimestampMs()
                    : null;

                if ($viewerSide !== null && $viewerEvidenceCount === 1 && $latestAi->isResubmissionRequestedFor($viewerSide)) {
                    return [
                        'tone' => 'resubmit',
                        'badge' => __('Resubmission Required'),
                        'title' => __('Screenshot verification failed — please resubmit'),
                        'body' => __('The screenshot you submitted did not pass verification. Please submit a clear, unedited full-screen final scoreboard screenshot from this match (Attempt 2 of 2).'),
                        'feedback' => $latestAi->feedbackForSide($viewerSide)
                            ?? __('Verification flagged an issue with your screenshot. Please upload a valid final match scoreboard screenshot.'),
                        'warning' => __('Warning: If your resubmitted screenshot is still invalid, unrelated, or edited, this dispute will be escalated to Admin Review. If dishonest evidence or cheating is confirmed, account strikes, penalties, or balance charges may apply.'),
                        'can_resubmit' => true,
                        'deadline_ms' => $deadlineMs,
                        'deadline_label' => __('Time remaining to resubmit'),
                    ];
                }

                if ($latestAi->hasPendingResubmission()) {
                    if ($viewerEvidenceCount >= 2) {
                        return [
                            'tone' => 'waiting',
                            'badge' => __('Waiting for Opponent'),
                            'title' => __('Resubmission received — waiting for opponent'),
                            'body' => __('Your corrected screenshot has been received. Automated review will start as soon as your opponent submits or when the timer ends.'),
                            'deadline_ms' => $deadlineMs,
                            'deadline_label' => __('Automated review starts automatically in'),
                        ];
                    }

                    return [
                        'tone' => 'waiting',
                        'badge' => __('Under Automated Review'),
                        'title' => __('Verification in progress — awaiting updated proof'),
                        'body' => __('Your screenshot has been received. Your opponent has been asked to submit clearer proof before verification is finalized.'),
                        'deadline_ms' => $deadlineMs,
                        'deadline_label' => __('Resubmission window ends in'),
                    ];
                }

                if ($blockedReason === 'resubmission_timeout_admin_review') {
                    return [
                        'tone' => 'escalated',
                        'badge' => __('Admin Review'),
                        'title' => __('Escalated to Admin Review'),
                        'body' => __('The resubmission window expired without updated proof. This dispute has been escalated to a tournament admin for manual review.'),
                    ];
                }

                if ($blockedReason === 'resubmission_failed_admin_review') {
                    $flaggedSides = is_array($latestAi->flagged_players_json) ? $latestAi->flagged_players_json : [];
                    $viewerWasFlagged = $viewerSide !== null && ($flaggedSides === [] || in_array($viewerSide, $flaggedSides, true));
                    $analysisFinding = $viewerWasFlagged
                        ? ($latestAi->feedbackForSide($viewerSide)
                            ?? __('Verification found that your resubmitted screenshot still did not meet the required final scoreboard proof for this match.'))
                        : __('Your opponent\'s resubmitted screenshot still could not be verified, so all submitted proof has been sent to an admin.');

                    return [
                        'tone' => 'escalated',
                        'badge' => __('Admin Review'),
                        'title' => __('Escalated to Admin Review'),
                        'body' => __('The resubmitted screenshot still could not be verified. This dispute has been escalated to a tournament admin for manual review.'),
                        'feedback' => $analysisFinding,
                        'warning' => $viewerWasFlagged
                            ? __('Warning: If an administrator confirms that you are cheating or submitting false evidence, your account may be permanently banned and you may lose your balance, payouts, and financial records.')
                            : null,
                    ];
                }

                if ($blockedReason === 'awaiting_opponent_response_window') {
                    return [
                        'tone' => 'waiting',
                        'badge' => __('Awaiting Opponent'),
                        'title' => __('Evidence received — waiting for opponent'),
                        'body' => __('Your proof has been received. Waiting for your opponent to submit evidence before the review is finalized.'),
                    ];
                }

                $isInconclusive = $latestAi->suggested_resolution === DisputeAiAnalysis::SUGGESTED_NEEDS_HUMAN
                    || $latestAi->suggested_resolution === DisputeAiAnalysis::SUGGESTED_REMATCH
                    || ! empty($latestAi->red_flags_json)
                    || str_starts_with($blockedReason, 'red_flags_present')
                    || $blockedReason === 'confidence_below_threshold';

                if ($isInconclusive) {
                    return [
                        'tone' => 'escalated',
                        'badge' => __('Admin Review'),
                        'title' => __('No clear winner verified — escalated to Admin'),
                        'body' => $distinctUploadersCount >= 2
                            ? __('Both players submitted evidence, but no clear winner could be verified from the screenshots. A tournament admin will now review the proof and decide the final result.')
                            : __('No clear winner could be verified from the submitted evidence. A tournament admin will review the proof and decide the final result.'),
                    ];
                }

                return [
                    'tone' => 'escalated',
                    'badge' => __('Admin Review'),
                    'title' => __('Queued for Admin resolution'),
                    'body' => $distinctUploadersCount >= 2
                        ? __('Both players have submitted their evidence. A tournament admin will review the screenshots and finalize the match result.')
                        : __('Your evidence has been received. A tournament admin will review the dispute and finalize the match result.'),
                ];
            }

            if ($latestAi->status === DisputeAiAnalysis::STATUS_FAILED) {
                return [
                    'tone' => 'escalated',
                    'badge' => __('Admin Review'),
                    'title' => __('Queued for Admin review'),
                    'body' => $distinctUploadersCount >= 2
                        ? __('Both players have submitted their evidence. A tournament admin will review the screenshots and decide the final result.')
                        : __('Your evidence has been received. A tournament admin will review your proof and resolve this dispute.'),
                ];
            }
        }

        if ($distinctUploadersCount >= 2) {
            return [
                'tone' => 'escalated',
                'badge' => __('Admin Review'),
                'title' => __('Both responses submitted — pending Admin review'),
                'body' => __('Both players have submitted their evidence. A tournament admin will review the proof and decide the final result.'),
            ];
        }

        return null;
    }
}
