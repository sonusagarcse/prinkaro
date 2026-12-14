<?php

namespace App\Services;

use App\Models\DuplexJob;
use App\Models\DuplexJobLog;
use App\Models\DuplexProfile;
use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DuplexJobService
{
    public function ensureDuplexJobForPrintJob(PrintJob $job, ?Printer $printer = null): ?DuplexJob
    {
        $config = $job->configuration ?? [];
        if (($config['print_side'] ?? 'single') !== 'double') {
            return null;
        }

        $printer = $printer ?? $job->printer;
        $isAuto = (bool) ($printer?->capabilities?->supports_duplex);
        $mode = $isAuto ? DuplexProfile::MODE_AUTO : DuplexProfile::MODE_MANUAL;

        $totalPages = max(1, (int) ($job->pages_count ?: ($job->document?->page_count ?? 1)));
        $copies = max(1, (int) $job->copies);
        $totalSheets = (int) ceil($totalPages / 2) * $copies;

        return DB::transaction(function () use ($job, $printer, $isAuto, $mode, $totalPages, $totalSheets) {
            $existing = DuplexJob::where('print_job_id', $job->id)->first();
            if ($existing) {
                if ($printer && (int) $existing->printer_id !== (int) $printer->id) {
                    $existing->update([
                        'printer_id' => $printer->id,
                        'duplex_mode' => $mode,
                    ]);
                }
                return $existing->fresh();
            }

            $dj = DuplexJob::create([
                'shop_id' => $job->shop_id,
                'print_job_id' => $job->id,
                'printer_id' => $printer?->id,
                'duplex_mode' => $mode,
                'total_pages' => $totalPages,
                'total_sheets' => $totalSheets,
                'first_pass_status' => DuplexJob::STAGE_QUEUED,
                'second_pass_status' => $isAuto ? 'AUTO_DRIVER' : 'PENDING',
                'operator_confirmation' => $isAuto,
                'current_stage' => DuplexJob::STAGE_QUEUED,
            ]);

            DuplexJobLog::create([
                'duplex_job_id' => $dj->id,
                'pass_number' => 0,
                'status' => DuplexJob::STAGE_QUEUED,
                'error_message' => "Duplex job created ({$mode}, {$totalPages} pages, {$totalSheets} sheets).",
                'created_at' => now(),
            ]);

            return $dj;
        });
    }

    public function updatePassStatus(
        DuplexJob $duplexJob,
        int $passNumber,
        string $status,
        ?string $errorMessage = null
    ): DuplexJob {
        return DB::transaction(function () use ($duplexJob, $passNumber, $status, $errorMessage) {
            /** @var DuplexJob $locked */
            $locked = DuplexJob::lockForUpdate()->findOrFail($duplexJob->id);

            if ($passNumber === 2 && !$locked->operator_confirmation && !in_array($status, [DuplexJob::STAGE_CANCELLED, 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'operator_confirmation' => 'Second pass cannot start without operator paper reinsertion confirmation.',
                ]);
            }

            $normalized = match ($status) {
                'printing' => $passNumber === 1 ? DuplexJob::STAGE_FIRST_PASS_PRINTING : DuplexJob::STAGE_SECOND_PASS_PRINTING,
                'submitted' => $passNumber === 1 ? DuplexJob::STAGE_FIRST_PASS_SUBMITTED : DuplexJob::STAGE_SECOND_PASS_SUBMITTED,
                'completed' => DuplexJob::STAGE_COMPLETED,
                'failed' => DuplexJob::STAGE_FAILED,
                'cancelled' => DuplexJob::STAGE_CANCELLED,
                default => $status,
            };

            $updates = ['current_stage' => $normalized];

            if ($passNumber === 1) {
                $updates['first_pass_status'] = $normalized;
                if ($normalized === DuplexJob::STAGE_FIRST_PASS_SUBMITTED) {
                    $updates['second_pass_status'] = DuplexJob::STAGE_WAITING_REINSERTION;
                    $updates['current_stage'] = DuplexJob::STAGE_WAITING_REINSERTION;
                }
            } elseif ($passNumber === 2) {
                // Preserve first_pass_status! Never overwrite pass 1 on pass 2 failure.
                $updates['second_pass_status'] = $normalized;
                if ($normalized === DuplexJob::STAGE_FAILED) {
                    $updates['current_stage'] = DuplexJob::STAGE_MANUAL_REVIEW;
                }
            }

            $locked->update($updates);
            $status = $normalized;

            if ($status === DuplexJob::STAGE_COMPLETED) {
                $locked->printJob?->update([
                    'status' => PrintJob::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
                $locked->loadMissing('printJob.document');
                app(DocumentService::class)->deleteIfAllPrintJobsCompleted($locked->printJob?->document);
            } elseif ($status === DuplexJob::STAGE_CANCELLED) {
                $locked->printJob?->update(['status' => PrintJob::STATUS_CANCELLED]);
            } elseif ($status === DuplexJob::STAGE_FAILED) {
                $locked->printJob?->update([
                    'status' => PrintJob::STATUS_FAILED,
                    'failure_reason' => $errorMessage ?? "Pass {$passNumber} failed.",
                ]);
            }

            DuplexJobLog::create([
                'duplex_job_id' => $locked->id,
                'pass_number' => $passNumber,
                'status' => $status,
                'error_message' => $errorMessage,
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function confirmPaperReinserted(DuplexJob $duplexJob): DuplexJob
    {
        return DB::transaction(function () use ($duplexJob) {
            /** @var DuplexJob $locked */
            $locked = DuplexJob::lockForUpdate()->findOrFail($duplexJob->id);

            if (in_array($locked->current_stage, [DuplexJob::STAGE_COMPLETED, DuplexJob::STAGE_CANCELLED], true)) {
                throw new \RuntimeException('Duplex job is already closed.');
            }
            if (!in_array((string) $locked->first_pass_status, [DuplexJob::STAGE_FIRST_PASS_SUBMITTED, DuplexJob::STAGE_COMPLETED, 'submitted', 'completed'], true)) {
                throw new \RuntimeException('First pass must complete before confirming paper reinsertion.');
            }

            $locked->update([
                'operator_confirmation' => true,
                'confirmed_at' => now(),
                'second_pass_status' => DuplexJob::STAGE_SECOND_PASS_READY,
                'current_stage' => DuplexJob::STAGE_SECOND_PASS_READY,
            ]);

            DuplexJobLog::create([
                'duplex_job_id' => $locked->id,
                'pass_number' => 2,
                'status' => DuplexJob::STAGE_SECOND_PASS_READY,
                'error_message' => 'Operator confirmed paper reinsertion.',
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function retrySecondPass(DuplexJob $duplexJob): DuplexJob
    {
        return DB::transaction(function () use ($duplexJob) {
            /** @var DuplexJob $locked */
            $locked = DuplexJob::lockForUpdate()->findOrFail($duplexJob->id);

            if (in_array($locked->current_stage, [DuplexJob::STAGE_COMPLETED, DuplexJob::STAGE_CANCELLED], true)) {
                throw new \RuntimeException('Duplex job is already closed.');
            }
            if (!in_array((string) $locked->first_pass_status, [DuplexJob::STAGE_FIRST_PASS_SUBMITTED, DuplexJob::STAGE_COMPLETED, 'submitted', 'completed'], true)) {
                throw new \RuntimeException('First pass must complete before confirming paper reinsertion.');
            }

            $locked->update([
                'operator_confirmation' => true,
                'second_pass_status' => DuplexJob::STAGE_SECOND_PASS_READY,
                'current_stage' => DuplexJob::STAGE_SECOND_PASS_READY,
            ]);

            DuplexJobLog::create([
                'duplex_job_id' => $locked->id,
                'pass_number' => 2,
                'status' => DuplexJob::STAGE_SECOND_PASS_READY,
                'error_message' => 'Operator initiated Second Pass retry (First Pass preserved).',
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });
    }
}
