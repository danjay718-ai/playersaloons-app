<?php

declare(strict_types=1);

namespace App\Modules\Match\Actions;

use App\Modules\Match\Jobs\ProcessDisputeResubmissionTimeoutJob;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\GameMatch;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Models\MatchEvidence;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Tournament\Models\Round;
use App\Modules\Tournament\Models\Tournament;
use App\Shared\Enums\DisputeResolution;
use App\Shared\Enums\DisputeStatus;
use App\Shared\Enums\MatchStatus;
use App\Shared\Support\DecimalMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class EvaluateAiDisputeAutoResolveAction
{
    public function __construct(
        private readonly AiDisputeSettings $settings,
        private readonly ResolveDisputeByAiAction $resolveByAi,
    ) {}

    public function execute(int $disputeId): bool
    {
        return (bool) DB::transaction(function () use ($disputeId): bool {
            $matchId = MatchDispute::query()->whereKey($disputeId)->value('match_id');
            if ($matchId === null) {
                return false;
            }

            $tournamentId = GameMatch::query()->whereKey($matchId)->value('tournament_id');
            if ($tournamentId === null) {
                return false;
            }

            // Lock ordering invariant: Tournament -> GameMatch -> MatchDispute
            $tournament = Tournament::query()->lockForUpdate()->find($tournamentId);
            $match = GameMatch::query()
                ->with(['playerARegistration.rosterMembers', 'playerBRegistration.rosterMembers'])
                ->lockForUpdate()
                ->find($matchId);
            $dispute = MatchDispute::query()->lockForUpdate()->find($disputeId);

            if (! $tournament instanceof Tournament || ! $match instanceof GameMatch || ! $dispute instanceof MatchDispute) {
                return false;
            }

            if (! in_array($dispute->status, [DisputeStatus::OPEN, DisputeStatus::UNDER_REVIEW], true) || $match->status !== MatchStatus::DISPUTED) {
                return false;
            }

            $latestAnalysis = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->orderByDesc('analysis_version')
                ->first();

            if (! $latestAnalysis instanceof DisputeAiAnalysis) {
                return false;
            }

            if (! $this->settings->enabled()) {
                return $this->block($latestAnalysis, 'ai_disputes_disabled', escalatedToAdmin: true);
            }

            $hasInProgressAnalysis = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->whereIn('status', [DisputeAiAnalysis::STATUS_PENDING, DisputeAiAnalysis::STATUS_PROCESSING])
                ->exists();

            if ($hasInProgressAnalysis || $latestAnalysis->status !== DisputeAiAnalysis::STATUS_COMPLETED) {
                return $this->block($latestAnalysis, 'analysis_not_ready', escalatedToAdmin: false);
            }

            $evidenceRows = MatchEvidence::query()
                ->where('dispute_id', $dispute->id)
                ->get(['id', 'uploaded_by', 'attempt_number', 'created_at']);

            // Concurrency & freshness guard under MatchDispute lock
            $evidenceCount = $evidenceRows->count();
            if ($evidenceCount < 1 || $evidenceCount !== (int) $latestAnalysis->evidence_count) {
                return $this->block($latestAnalysis, 'analysis_stale_evidence_changed', escalatedToAdmin: false);
            }

            $sideAttempts = [
                DisputeAiAnalysis::SIDE_PLAYER_A => 0,
                DisputeAiAnalysis::SIDE_PLAYER_B => 0,
            ];
            foreach ($evidenceRows as $row) {
                $uploaderId = (int) $row->uploaded_by;
                if ($match->playerARegistration?->includesUser($uploaderId)) {
                    $sideAttempts[DisputeAiAnalysis::SIDE_PLAYER_A]++;
                } elseif ($match->playerBRegistration?->includesUser($uploaderId)) {
                    $sideAttempts[DisputeAiAnalysis::SIDE_PLAYER_B]++;
                }
            }

            $sidesWithEvidence = array_keys(array_filter(
                $sideAttempts,
                static fn (int $count): bool => $count > 0
            ));

            // Evaluate resubmittable red flags BEFORE shadow-mode or opponent-window checks so invalid screenshots
            // immediately prompt a 1-time resubmission (with a 5-minute deadline) and escalate to admin if Attempt #2
            // still fails or if a side already had a prior resubmission opportunity.
            $resubmittableFlags = $latestAnalysis->resubmittableRedFlags();
            if ($resubmittableFlags !== []) {
                $flaggedSides = is_array($latestAnalysis->flagged_players_json) && $latestAnalysis->flagged_players_json !== []
                    ? array_values(array_intersect($latestAnalysis->flagged_players_json, $sidesWithEvidence))
                    : $sidesWithEvidence;

                if ($flaggedSides === []) {
                    $flaggedSides = $sidesWithEvidence;
                }

                // Track any side that already received a resubmission opportunity in an earlier AI analysis
                // (prevents infinite resubmission loops if an opponent missed their 5-minute resubmission timer).
                $priorAnalyses = DisputeAiAnalysis::query()
                    ->where('match_dispute_id', $dispute->id)
                    ->where('id', '!=', $latestAnalysis->id)
                    ->where('status', DisputeAiAnalysis::STATUS_COMPLETED)
                    ->get(['flagged_players_json', 'auto_resolve_blocked_reason', 'resubmission_requested_for_json']);

                $previouslyGivenResubmissionChance = [];
                foreach ($priorAnalyses as $prior) {
                    if ($prior->auto_resolve_blocked_reason === 'awaiting_player_resubmission') {
                        foreach (is_array($prior->flagged_players_json) ? $prior->flagged_players_json : [] as $side) {
                            $previouslyGivenResubmissionChance[$side] = true;
                        }
                    }
                    foreach (is_array($prior->resubmission_requested_for_json) ? $prior->resubmission_requested_for_json : [] as $side) {
                        $previouslyGivenResubmissionChance[$side] = true;
                    }
                }

                $resubmissionRequestedFor = [];
                $hasFailedSecondAttempt = false;

                foreach ($flaggedSides as $side) {
                    if (($sideAttempts[$side] ?? 0) >= 2 || isset($previouslyGivenResubmissionChance[$side])) {
                        $hasFailedSecondAttempt = true;
                    } elseif (($sideAttempts[$side] ?? 0) === 1) {
                        $resubmissionRequestedFor[] = $side;
                    }
                }

                if ($hasFailedSecondAttempt) {
                    return $this->block(
                        $latestAnalysis,
                        'resubmission_failed_admin_review',
                        escalatedToAdmin: true,
                        resubmissionRequestedFor: [],
                        resubmissionDeadlineAt: null,
                    );
                }

                if ($resubmissionRequestedFor !== []) {
                    $deadline = now()->addMinutes($this->settings->resubmissionWindowMinutes());
                    $result = $this->block(
                        $latestAnalysis,
                        'awaiting_player_resubmission',
                        escalatedToAdmin: false,
                        resubmissionRequestedFor: array_values(array_unique($resubmissionRequestedFor)),
                        resubmissionDeadlineAt: $deadline,
                    );

                    $disputeIdForTimeout = (int) $dispute->id;
                    $analysisIdForTimeout = (int) $latestAnalysis->id;
                    DB::afterCommit(static function () use ($disputeIdForTimeout, $analysisIdForTimeout, $deadline): void {
                        ProcessDisputeResubmissionTimeoutJob::dispatch($disputeIdForTimeout, $analysisIdForTimeout)
                            ->delay($deadline);
                    });

                    return $result;
                }
            }

            // Non-resubmittable red flags (e.g. prompt injection or PlayStrategy aborted game) escalate straight to admin.
            $allRedFlags = is_array($latestAnalysis->red_flags_json) ? $latestAnalysis->red_flags_json : [];
            if ($allRedFlags !== []) {
                return $this->block(
                    $latestAnalysis,
                    'red_flags_present:'.implode(',', array_slice($allRedFlags, 0, 3)),
                    escalatedToAdmin: true,
                );
            }

            if ($this->settings->mode() !== AiDisputeSettings::MODE_AUTO_RESOLVE) {
                return $this->block($latestAnalysis, 'shadow_mode_enabled', escalatedToAdmin: true);
            }

            // Fairness wait rule: require BOTH distinct participant sides OR elapsed response window since 1st upload.
            if (count($sidesWithEvidence) < 2) {
                $firstEvidenceAt = $evidenceRows->min('created_at');

                if ($firstEvidenceAt === null) {
                    return $this->block($latestAnalysis, 'awaiting_opponent_evidence', escalatedToAdmin: false);
                }

                $windowDeadline = Carbon::parse($firstEvidenceAt)
                    ->addMinutes($this->settings->evidenceWindowMinutes());

                if (now()->lessThan($windowDeadline)) {
                    return $this->block($latestAnalysis, 'awaiting_opponent_response_window', escalatedToAdmin: false);
                }
            }

            // Only strictly clear player_a / player_b rulings are eligible
            $resolution = match ($latestAnalysis->suggested_resolution) {
                DisputeAiAnalysis::SUGGESTED_PLAYER_A => DisputeResolution::PLAYER_A,
                DisputeAiAnalysis::SUGGESTED_PLAYER_B => DisputeResolution::PLAYER_B,
                default => null,
            };

            if ($resolution === null) {
                return $this->block($latestAnalysis, 'suggested_resolution_requires_human', escalatedToAdmin: true);
            }

            if ((float) $latestAnalysis->confidence < $this->settings->minConfidence()) {
                return $this->block($latestAnalysis, 'confidence_below_threshold', escalatedToAdmin: true);
            }

            // Financial cap in locked platform currency (integer minor units)
            $capMinor = DecimalMoney::toMinor($this->settings->maxPrizeCap());
            $entryFeeMinor = DecimalMoney::toMinor(number_format((float) $tournament->entry_fee, 2, '.', ''));
            $prizePoolAmount = max(
                (float) ($tournament->advertised_prize_pool ?? 0),
                (float) $tournament->prize_pool,
                (float) ($tournament->prize_1st ?? 0) + (float) ($tournament->prize_2nd ?? 0)
            );
            $prizePoolMinor = DecimalMoney::toMinor(number_format($prizePoolAmount, 2, '.', ''));

            if ($prizePoolMinor > $capMinor || $entryFeeMinor > $capMinor) {
                return $this->block($latestAnalysis, 'exceeds_max_prize_cap', escalatedToAdmin: true);
            }

            // Finals protection: never auto-resolve tournament finals or single-round finals
            if ($this->isTournamentFinal($tournament, $match)) {
                return $this->block($latestAnalysis, 'tournament_final_requires_human', escalatedToAdmin: true);
            }

            $this->resolveByAi->executeLocked($dispute, $match, $latestAnalysis, $resolution);

            return true;
        });
    }

    /**
     * @param  list<string>  $resubmissionRequestedFor
     */
    private function block(
        DisputeAiAnalysis $analysis,
        string $reason,
        bool $escalatedToAdmin,
        array $resubmissionRequestedFor = [],
        ?Carbon $resubmissionDeadlineAt = null,
    ): bool {
        $analysis->forceFill([
            'auto_resolve_eligible' => false,
            'auto_resolve_blocked_reason' => mb_substr($reason, 0, 191),
            'resubmission_requested_for_json' => $resubmissionRequestedFor,
            'resubmission_deadline_at' => $resubmissionDeadlineAt,
            'escalated_to_admin' => $escalatedToAdmin,
        ])->save();

        return false;
    }

    private function isTournamentFinal(Tournament $tournament, GameMatch $match): bool
    {
        if ((int) $tournament->max_participants <= 2) {
            return true;
        }

        $matchRoundNumber = Round::query()->whereKey($match->round_id)->value('round_number');
        if ($matchRoundNumber === null) {
            return true;
        }

        $maxRoundNumber = Round::query()
            ->whereHas('bracket', fn ($q) => $q->where('tournament_id', $tournament->id))
            ->max('round_number');

        if ($maxRoundNumber === null || (int) $maxRoundNumber <= 1) {
            return true;
        }

        return (int) $matchRoundNumber >= (int) $maxRoundNumber;
    }
}
