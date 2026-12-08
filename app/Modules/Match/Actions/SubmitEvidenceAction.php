<?php

declare(strict_types=1);

namespace App\Modules\Match\Actions;

use App\Modules\Match\Events\BroadcastDisputeAiStatusUpdated;
use App\Modules\Match\Events\BroadcastMatchUpdated;
use App\Modules\Match\Jobs\EvaluateAiDisputeAutoResolveJob;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Models\MatchEvidence;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Tournament\Events\BroadcastTournamentUpdated;
use App\Shared\Enums\DisputeStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Throwable;

class SubmitEvidenceAction
{
    private const MAX_FILE_BYTES = 2 * 1024 * 1024; // 2 MB

    /**
     * @var string[]
     */
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * Submit evidence (Attempt #1, or Attempt #2 when resubmission is requested after a red flag).
     */
    public function execute(MatchDispute $dispute, int $uploadedByUserId, ?UploadedFile $file, ?string $reason = null): MatchEvidence
    {
        if ($file === null) {
            throw new InvalidArgumentException(__('Please upload a screenshot before submitting your dispute.'));
        }

        if ($reason !== null && (mb_strlen(trim($reason)) < 10 || mb_strlen($reason) > 2000)) {
            throw new InvalidArgumentException('A dispute reason must be between 10 and 2000 characters.');
        }

        $distinctSidesCount = 0;
        $holdForOpponentResubmission = false;
        $activeResubmissionAnalysisId = null;

        $evidence = DB::transaction(function () use (
            $dispute,
            $uploadedByUserId,
            $file,
            $reason,
            &$distinctSidesCount,
            &$holdForOpponentResubmission,
            &$activeResubmissionAnalysisId
        ): MatchEvidence {
            $dispute = MatchDispute::query()
                ->with(['match.playerARegistration.rosterMembers', 'match.playerBRegistration.rosterMembers'])
                ->lockForUpdate()
                ->findOrFail($dispute->id);

            // Validate dispute status
            if ($dispute->status === DisputeStatus::RESOLVED) {
                throw new LogicException('Cannot submit evidence to a resolved dispute.');
            }

            $isPlayerA = (bool) $dispute->match->playerARegistration?->includesUser($uploadedByUserId);
            $isPlayerB = (bool) $dispute->match->playerBRegistration?->includesUser($uploadedByUserId);

            // Validate submitter is a participant
            if (! $isPlayerA && ! $isPlayerB) {
                throw new InvalidArgumentException('Only match participants can submit evidence.');
            }

            $uploaderSide = $isPlayerA ? DisputeAiAnalysis::SIDE_PLAYER_A : DisputeAiAnalysis::SIDE_PLAYER_B;
            $opponentSide = $uploaderSide === DisputeAiAnalysis::SIDE_PLAYER_A
                ? DisputeAiAnalysis::SIDE_PLAYER_B
                : DisputeAiAnalysis::SIDE_PLAYER_A;

            $existingEvidence = MatchEvidence::query()
                ->where('dispute_id', $dispute->id)
                ->get(['id', 'uploaded_by', 'attempt_number']);

            $sideAttempts = [
                DisputeAiAnalysis::SIDE_PLAYER_A => 0,
                DisputeAiAnalysis::SIDE_PLAYER_B => 0,
            ];
            foreach ($existingEvidence as $row) {
                $rowUserId = (int) $row->uploaded_by;
                if ($dispute->match->playerARegistration?->includesUser($rowUserId)) {
                    $sideAttempts[DisputeAiAnalysis::SIDE_PLAYER_A]++;
                } elseif ($dispute->match->playerBRegistration?->includesUser($rowUserId)) {
                    $sideAttempts[DisputeAiAnalysis::SIDE_PLAYER_B]++;
                }
            }

            $latestAi = DisputeAiAnalysis::query()
                ->where('match_dispute_id', $dispute->id)
                ->orderByDesc('analysis_version')
                ->first();

            $uploaderAttempts = $sideAttempts[$uploaderSide];
            $attemptNumber = 1;
            if ($uploaderAttempts === 1) {
                if (! $latestAi instanceof DisputeAiAnalysis || ! $latestAi->isResubmissionRequestedFor($uploaderSide)) {
                    throw new LogicException('You have already submitted evidence for this dispute.');
                }

                if ($latestAi->resubmission_deadline_at !== null && $latestAi->resubmission_deadline_at->isPast()) {
                    throw new LogicException('The resubmission timer has expired. Your dispute is being processed with the available evidence.');
                }

                $attemptNumber = 2;
            } elseif ($uploaderAttempts >= 2) {
                throw new LogicException('You have already used your resubmission attempt. This dispute has been escalated for admin review.');
            }

            if (! $file->isValid()) {
                throw new InvalidArgumentException('Uploaded file is invalid.');
            }

            if ($file->getSize() > self::MAX_FILE_BYTES) {
                throw new InvalidArgumentException('Evidence file size exceeds the 2MB limit.');
            }

            if (! in_array($file->getMimeType(), self::ALLOWED_MIME_TYPES, true)) {
                throw new InvalidArgumentException('Invalid file type. Only JPEG, PNG, and WebP images are allowed.');
            }

            // Store screenshots on private disk (served via authorized MatchEvidenceController).
            $path = $file->store("disputes/{$dispute->id}/evidence", 'local');
            if ($path === false) {
                throw new LogicException('Failed to store evidence file.');
            }

            // Update dispute status to under_review if it was open
            if ($dispute->status === DisputeStatus::OPEN) {
                $dispute->status = DisputeStatus::UNDER_REVIEW;
                $dispute->save();
            }

            $sideAttempts[$uploaderSide]++;
            $distinctSidesCount = count(array_filter($sideAttempts, static fn (int $count): bool => $count > 0));

            // If we are inside an active resubmission window, hold the 2nd AI review until the opponent also
            // submits (either their requested Attempt #2 or their missing Attempt #1) or the 5-minute timer expires.
            if (
                $latestAi instanceof DisputeAiAnalysis
                && $latestAi->hasPendingResubmission()
                && $latestAi->resubmission_deadline_at !== null
                && $latestAi->resubmission_deadline_at->isFuture()
            ) {
                $opponentStillOwesResubmission = $latestAi->isResubmissionRequestedFor($opponentSide)
                    && $sideAttempts[$opponentSide] < 2;
                $opponentHasNoEvidenceYet = $sideAttempts[$opponentSide] === 0;

                if ($opponentStillOwesResubmission || $opponentHasNoEvidenceYet) {
                    $holdForOpponentResubmission = true;
                    $activeResubmissionAnalysisId = (int) $latestAi->id;
                }
            }

            // Create immutable MatchEvidence record (preserves Attempt #1 for forensic audit when Attempt #2 is added)
            return MatchEvidence::query()->create([
                'uuid' => Str::uuid()->toString(),
                'dispute_id' => $dispute->id,
                'uploaded_by' => $uploadedByUserId,
                'attempt_number' => $attemptNumber,
                'file_path' => $path,
                'reason' => $reason !== null ? trim($reason) : null,
                'created_at' => Carbon::now(),
            ]);
        });

        $match = $evidence->dispute()->with('match.tournament:id,uuid')->firstOrFail()->match;
        BroadcastMatchUpdated::dispatch((string) $match->uuid, 'dispute_evidence_submitted');
        BroadcastTournamentUpdated::dispatch((string) $match->tournament->uuid, 'dispute_evidence_submitted', (string) $match->uuid);

        $aiSettings = app(AiDisputeSettings::class);
        if ($aiSettings->isActive()) {
            if ($holdForOpponentResubmission && $activeResubmissionAnalysisId !== null) {
                try {
                    BroadcastDisputeAiStatusUpdated::dispatch(
                        (string) $match->uuid,
                        (int) $evidence->dispute_id,
                        $activeResubmissionAnalysisId,
                        DisputeAiAnalysis::STATUS_COMPLETED,
                        'waiting_resubmission',
                    );
                } catch (Throwable $exception) {
                    Log::warning('Failed to broadcast waiting-for-opponent resubmission update.', [
                        'dispute_id' => $evidence->dispute_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            } else {
                app(DispatchAiDisputeAnalysisAction::class)->execute((int) $evidence->dispute_id);

                if ($distinctSidesCount === 1 && (int) $evidence->attempt_number === 1) {
                    EvaluateAiDisputeAutoResolveJob::dispatch((int) $evidence->dispute_id)
                        ->delay(now()->addMinutes($aiSettings->evidenceWindowMinutes()));
                }
            }
        }

        return $evidence;
    }
}
