<?php

namespace App\Modules\Ingestion;

use App\Modules\Admin\AuditLogger;
use App\Modules\Alerts\AdminNotifier;
use App\Modules\Ingestion\Models\SourceState;

/** Whether a source may be read. A refusal opens the circuit, and only a person closes it. */
final class CircuitBreaker
{
    public function __construct(private AuditLogger $audit, private AdminNotifier $admins) {}

    public function state(string $source): SourceState
    {
        // A new source starts paused, so nothing is collected before an admin says so.
        return SourceState::query()->firstOrCreate(['source' => $source], ['circuit' => 'paused', 'reason' => 'Not started yet', 'changed_at' => now()]);
    }

    public function assertRunning(string $source): SourceState
    {
        $state = $this->state($source);
        if ($state->circuit !== 'running') {
            throw new CollectorStopped("$source is {$state->circuit}: {$state->reason}");
        }

        return $state;
    }

    public function open(string $source, string $reason): never
    {
        $this->change($source, 'open', $reason, null);
        $this->admins->send("সংগ্রহ বন্ধ হয়েছে: $source", "কারণ: {$reason}। একজন মানুষ চালু না করা পর্যন্ত বন্ধ থাকবে।", "circuit:$source:".now()->timestamp);

        throw new CollectorStopped("$source refused: $reason");
    }

    public function pause(string $source, string $reason, ?int $userId): void
    {
        $this->change($source, 'paused', $reason, $userId);
    }

    public function resume(string $source, string $reason, ?int $userId): void
    {
        $this->change($source, 'running', $reason, $userId);
        $this->state($source)->update(['failures' => 0, 'retry_at' => null]);
    }

    private function change(string $source, string $circuit, string $reason, ?int $userId): void
    {
        $this->state($source)->update(['circuit' => $circuit, 'reason' => mb_substr($reason, 0, 250), 'changed_at' => now(), 'changed_by' => $userId]);
        $this->audit->record("collector.$circuit", ['source' => $source, 'reason' => $reason], $userId);
    }
}
