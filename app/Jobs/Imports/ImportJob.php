<?php

namespace App\Jobs\Imports;

use App\Enums\ImportStatus;
use App\Jobs\Concerns\TenantAware;
use App\Models\LeadImport;
use App\Notifications\ImportFinished;
use App\Support\Audit\AuditLogger;
use App\Support\Imports\ImportFiles;
use App\Support\Notifications\Notify;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared behaviour of the import jobs (PROJECT_ARCHITECTURE.md §10.3):
 *  - runs inside the import's organization (TenantAware);
 *  - one job per import at a time (cache lock), so a retry never overlaps a slow run;
 *  - works for at most crm.imports.job_seconds, then queues itself again and resumes from
 *    the import's saved cursor. Every chunk is written in one transaction together with
 *    that cursor, so a crash or retry never processes a row twice.
 */
abstract class ImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAware;

    public int $tries = 3;

    // The one-pass read of a 100k-row XLSX takes ~30–40 s on shared hosting; chunks take ~15 s.
    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(int $organizationId, public int $importId)
    {
        $this->organizationId = $organizationId;
    }

    public function handle(): void
    {
        $lock = Cache::lock('lead-import:'.$this->importId, $this->timeout + 30);

        if (! $lock->get()) {
            $this->release(15);

            return;
        }

        try {
            $more = $this->work(microtime(true) + (int) config('crm.imports.job_seconds'));
        } finally {
            $lock->release();
        }

        if ($more) {
            static::dispatch($this->organizationId, $this->importId);
        }
    }

    /**
     * Processes chunks until the deadline. Returns true when there is more to do.
     */
    abstract protected function work(float $deadline): bool;

    public function failed(?Throwable $exception): void
    {
        Log::error('Lead import job failed', ['import_id' => $this->importId, 'exception' => $exception]);

        app(TenantContext::class)->runAs($this->organizationId, function () {
            $import = LeadImport::query()->find($this->importId);
            if ($import === null || in_array($import->status, [ImportStatus::Completed, ImportStatus::Cancelled], true)) {
                return;
            }

            $this->markFailed($import, __('The import stopped because of an unexpected error. Leads created before the error are kept. Please contact support if this repeats.'));
        });
    }

    protected function markFailed(LeadImport $import, string $message): void
    {
        $import->fill(['status' => ImportStatus::Failed, 'failure_message' => $message, 'completed_at' => now()])->save();
        app(AuditLogger::class)->record('import.failed', $import, [], ['message' => $message]);
        Notify::users((int) $import->uploaded_by, new ImportFinished((int) $import->organization_id, (int) $import->id, (string) $import->original_filename, true, message: $message));
        ImportFiles::delete($import);
    }
}
