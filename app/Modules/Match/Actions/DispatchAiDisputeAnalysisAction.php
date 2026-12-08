<?php

declare(strict_types=1);

namespace App\Modules\Match\Actions;

use App\Modules\Match\Events\BroadcastDisputeAiStatusUpdated;
use App\Modules\Match\Jobs\AnalyzeDisputeWithAiJob;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Models\MatchEvidence;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Tournament\Events\BroadcastTournamentUpdated;
use App\Shared\Enums\DisputeStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class DispatchAiDisputeAnalysisAction
{
    private const STALE_IN_PROGRESS_MINUTES = 5;

    public function __construct(
        private readonly AiDisputeSettings $settings,
    ) {}

    /**
     * Synchronously create (or reuse) a pending DisputeAiAnalysis row,
     * broadcast live status updates to player & admin, and queue the analysis job.
     */
    public function execute(int $disputeId, bool $manualTrigger = false): ?DisputeAiAnalysis
    {
        if (! $this->settings->isConfigured()) {
            return null;
        }

        if (! $manualTrigger && ! $this->settings->enabled()) {
            return null;
        }

        $matchUuid = null;
        $tournamentUuid = null;
        $shouldQueue = false;

        /** @var DisputeAiAnalysis|null $analysis */
        $analysis = DB::transaction(function () use ($disputeId, &$matchUuid, &$tournamentUuid, &$shouldQueue): ?DisputeAiAnalysis {
            $dispute = MatchDispute::query()
                ->with('match.tournament:id,uuid')
                ->lockForUpdate()
                ->find($disputeId);

            if (! $dispute instanceof MatchDispute || $dispute->status === DisputeStatus::RESOLVED) {
                return null;
            }

            $matchUuid = (string) $dispute->match->uuid;
            $tournamentUuid = (string) $dispute->match->tournament->uuid;

            // Expire any stale pending/processing records left behind by a crashed worker.
            DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->whereIn('status', [DisputeAiAnalysis::STATUS_PENDING, DisputeAiAnalysis::STATUS_PROCESSING])
                ->where('updated_at', '<=', now()->subMinutes(self::STALE_IN_PROGRESS_MINUTES))
                ->update([
                    'status' => DisputeAiAnalysis::STATUS_FAILED,
                    'error_message' => 'AI review timed out before completion.',
                    'auto_resolve_eligible' => false,
                    'auto_resolve_blocked_reason' => 'analysis_timed_out',
                    'escalated_to_admin' => true,
                    'updated_at' => now(),
                ]);

            $evidenceCount = MatchEvidence::query()
                ->where('dispute_id', $dispute->id)
                ->count();

            // Reuse an already-queued (not yet processing) pending row so back-to-back uploads collapse cleanly.
            $existingPending = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->where('status', DisputeAiAnalysis::STATUS_PENDING)
                ->orderByDesc('analysis_version')
                ->first();

            if ($existingPending instanceof DisputeAiAnalysis) {
                if ((int) $existingPending->evidence_count !== $evidenceCount) {
                    $existingPending->forceFill(['evidence_count' => $evidenceCount])->save();
                }

                return $existingPending;
            }

            $existingCount = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->count();

            if ($existingCount >= $this->settings->maxRunsPerDispute()) {
                return null;
            }

            $nextVersion = ((int) DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->max('analysis_version')) + 1;

            $shouldQueue = true;

            return DisputeAiAnalysis::query()->create([
                'uuid' => Str::uuid()->toString(),
                'match_dispute_id' => $dispute->id,
                'analysis_version' => $nextVersion,
                'evidence_count' => $evidenceCount,
                'provider' => $this->settings->provider(),
                'model' => $this->settings->model(),
                'status' => DisputeAiAnalysis::STATUS_PENDING,
            ]);
        });

        if (! $analysis instanceof DisputeAiAnalysis) {
            return null;
        }

        if ($shouldQueue) {
            AnalyzeDisputeWithAiJob::dispatch($disputeId, $manualTrigger, (int) $analysis->id);
        }

        if ($matchUuid !== null && $matchUuid !== '') {
            $this->broadcastStarted($matchUuid, $tournamentUuid, $disputeId, (int) $analysis->id);
        }

        return $analysis;
    }

    private function broadcastStarted(string $matchUuid, ?string $tournamentUuid, int $disputeId, int $analysisId): void
    {
        try {
            BroadcastDisputeAiStatusUpdated::dispatch(
                $matchUuid,
                $disputeId,
                $analysisId,
                DisputeAiAnalysis::STATUS_PENDING,
                'started',
            );
        } catch (Throwable $exception) {
            Log::warning('Failed to broadcast AI dispute review start.', [
                'dispute_id' => $disputeId,
                'analysis_id' => $analysisId,
                'error' => $exception->getMessage(),
            ]);
        }

        if ($tournamentUuid !== null && $tournamentUuid !== '') {
            try {
                BroadcastTournamentUpdated::dispatch($tournamentUuid, 'dispute_ai_review_started', $matchUuid);
            } catch (Throwable $exception) {
                Log::warning('Failed to broadcast tournament update on AI dispute review start.', [
                    'dispute_id' => $disputeId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
