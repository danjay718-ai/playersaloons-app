<?php

declare(strict_types=1);

namespace App\Modules\Match\Jobs;

use App\Modules\Match\Actions\ProcessDisputeResubmissionTimeoutAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessDisputeResubmissionTimeoutJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $disputeId,
        public readonly int $analysisId,
    ) {
        $this->afterCommit();
        $this->onQueue('default');
    }

    public function handle(ProcessDisputeResubmissionTimeoutAction $action): void
    {
        $action->execute($this->disputeId, $this->analysisId);
    }
}
