<?php

declare(strict_types=1);

namespace App\Modules\Match\Actions;

use App\Modules\Match\Events\BroadcastDisputeAiStatusUpdated;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Models\MatchEvidence;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Tournament\Events\BroadcastTournamentUpdated;
use App\Shared\Enums\DisputeStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessDisputeResubmissionTimeoutAction
{
    public function __construct(
        private readonly AiDisputeSettings $settings,
        private readonly DispatchAiDisputeAnalysisAction $dispatcher,
    ) {}

    /**
     * Handle expiration of the 5-minute resubmission window:
     * - If at least one player submitted/resubmitted during the window, run the next AI review now.
     * - If nobody submitted new proof before the deadline, escalate directly to Admin Review.
     */
    public function execute(int $disputeId, int $analysisId): bool
    {
        $shouldDispatchAi = false;
        $escalatedInfo = null;

        $handled = (bool) DB::transaction(function () use ($disputeId, $analysisId, &$shouldDispatchAi, &$escalatedInfo): bool {
            $dispute = MatchDispute::query()
                ->with('match.tournament:id,uuid')
                ->lockForUpdate()
                ->find($disputeId);

            if (! $dispute instanceof MatchDispute || $dispute->status === DisputeStatus::RESOLVED) {
                return false;
            }

            $latestAnalysis = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->orderByDesc('analysis_version')
                ->lockForUpdate()
                ->first();

            if (! $latestAnalysis instanceof DisputeAiAnalysis || (int) $latestAnalysis->id !== $analysisId) {
                return false;
            }

            if (! $latestAnalysis->hasPendingResubmission()) {
                return false;
            }

            if ($latestAnalysis->resubmission_deadline_at === null || $latestAnalysis->resubmission_deadline_at->isFuture()) {
                return false;
            }

            $currentEvidenceCount = MatchEvidence::query()
                ->where('dispute_id', $dispute->id)
                ->count();

            if ($currentEvidenceCount > (int) $latestAnalysis->evidence_count) {
                // At least one player submitted new proof during the window -> close resubmission window & trigger AI review.
                $latestAnalysis->forceFill([
                    'resubmission_requested_for_json' => [],
                    'resubmission_deadline_at' => null,
                ])->save();

                $shouldDispatchAi = true;

                return true;
            }

            // No new proof arrived before the 5-minute timer expired -> escalate directly to Admin Review.
            $latestAnalysis->forceFill([
                'resubmission_requested_for_json' => [],
                'resubmission_deadline_at' => null,
                'auto_resolve_eligible' => false,
                'auto_resolve_blocked_reason' => 'resubmission_timeout_admin_review',
                'escalated_to_admin' => true,
            ])->save();

            $escalatedInfo = [
                'match_uuid' => (string) $dispute->match->uuid,
                'tournament_uuid' => (string) $dispute->match->tournament->uuid,
                'analysis_id' => (int) $latestAnalysis->id,
            ];

            return true;
        });

        if (! $handled) {
            return false;
        }

        if ($shouldDispatchAi && $this->settings->isActive()) {
            $this->dispatcher->execute($disputeId);
        }

        if ($escalatedInfo !== null) {
            try {
                BroadcastDisputeAiStatusUpdated::dispatch(
                    $escalatedInfo['match_uuid'],
                    $disputeId,
                    $escalatedInfo['analysis_id'],
                    DisputeAiAnalysis::STATUS_COMPLETED,
                    'escalated',
                );
            } catch (Throwable $exception) {
                Log::warning('Failed to broadcast AI dispute resubmission timeout escalation.', [
                    'dispute_id' => $disputeId,
                    'error' => $exception->getMessage(),
                ]);
            }

            try {
                BroadcastTournamentUpdated::dispatch(
                    $escalatedInfo['tournament_uuid'],
                    'dispute_ai_escalated',
                    $escalatedInfo['match_uuid'],
                );
            } catch (Throwable $exception) {
                Log::warning('Failed to broadcast tournament update after resubmission timeout.', [
                    'dispute_id' => $disputeId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return true;
    }
}
