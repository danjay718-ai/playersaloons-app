<?php

declare(strict_types=1);

namespace App\Modules\Match\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class BroadcastDisputeAiStatusUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $matchUuid,
        public readonly int $disputeId,
        public readonly int $analysisId,
        public readonly string $status,
        public readonly string $stage,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('match.'.$this->matchUuid),
            new PrivateChannel('admin.disputes'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'dispute.ai.updated';
    }

    /**
     * @return array{match_uuid: string, dispute_id: int, analysis_id: int, status: string, stage: string}
     */
    public function broadcastWith(): array
    {
        return [
            'match_uuid' => $this->matchUuid,
            'dispute_id' => $this->disputeId,
            'analysis_id' => $this->analysisId,
            'status' => $this->status,
            'stage' => $this->stage,
        ];
    }
}
