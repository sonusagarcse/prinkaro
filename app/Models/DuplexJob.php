<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DuplexJob extends Model
{
    public const STAGE_QUEUED = 'QUEUED';
    public const STAGE_FIRST_PASS_PRINTING = 'FIRST_PASS_PRINTING';
    public const STAGE_FIRST_PASS_SUBMITTED = 'FIRST_PASS_SUBMITTED';
    public const STAGE_WAITING_REINSERTION = 'WAITING_FOR_PAPER_REINSERTION';
    public const STAGE_SECOND_PASS_READY = 'SECOND_PASS_READY';
    public const STAGE_SECOND_PASS_PRINTING = 'SECOND_PASS_PRINTING';
    public const STAGE_SECOND_PASS_SUBMITTED = 'SECOND_PASS_SUBMITTED';
    public const STAGE_COMPLETED = 'COMPLETED';
    public const STAGE_FAILED = 'FAILED';
    public const STAGE_CANCELLED = 'CANCELLED';
    public const STAGE_MANUAL_REVIEW = 'MANUAL_REVIEW_REQUIRED';

    protected $fillable = [
        'shop_id',
        'print_job_id',
        'printer_id',
        'duplex_mode',
        'total_pages',
        'total_sheets',
        'first_pass_status',
        'second_pass_status',
        'operator_confirmation',
        'confirmed_at',
        'current_stage',
    ];

    protected function casts(): array
    {
        return [
            'operator_confirmation' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function printJob(): BelongsTo
    {
        return $this->belongsTo(PrintJob::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DuplexJobLog::class);
    }
}
