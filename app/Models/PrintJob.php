<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PrintJob extends Model
{
    public const STATUS_QUEUED = 'QUEUED';
    public const STATUS_ASSIGNED = 'ASSIGNED';
    public const STATUS_DOWNLOADING = 'DOWNLOADING';
    public const STATUS_PRINTING = 'PRINTING';
    public const STATUS_SUBMITTED_TO_SPOOLER = 'SUBMITTED_TO_SPOOLER';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const AUTO_RECOVER_MAX_AGE_MINUTES = 5;

    protected $fillable = [
        'job_uid',
        'shop_id',
        'order_id',
        'order_item_id',
        'customer_id',
        'document_id',
        'device_id',
        'printer_id',
        'payment_id',
        'status',
        'waiting_for_printer',
        'awaiting_confirmation',
        'priority',
        'pages_count',
        'copies',
        'configuration',
        'spooler_job_id',
        'attempts',
        'failure_reason',
        'queued_at',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'waiting_for_printer' => 'boolean',
            'awaiting_confirmation' => 'boolean',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(LicenseDevice::class, 'device_id');
    }

    public function duplexJob(): HasOne
    {
        return $this->hasOne(DuplexJob::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PrintJobLog::class);
    }
}
