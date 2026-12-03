<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LicenseTransferRequest extends Model
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_UNDER_REVIEW = 'UNDER_REVIEW';
    public const STATUS_MORE_INFO = 'MORE_INFORMATION_REQUIRED';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_PENDING_ACTIVATION = 'TRANSFER_PENDING_ACTIVATION';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_CANCELLED = 'CANCELLED';

    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_MORE_INFO,
        self::STATUS_APPROVED,
        self::STATUS_PENDING_ACTIVATION,
    ];

    public const TYPES = [
        'normal_replacement' => 'Normal Device Replacement',
        'emergency_replacement' => 'Emergency Device Replacement',
        'windows_reinstall' => 'Windows Reinstallation',
        'hardware_failure' => 'Hardware Failure',
    ];

    public const REASONS = [
        'old_computer_damaged' => 'Old computer damaged',
        'computer_replaced' => 'Computer replaced',
        'windows_reinstalled' => 'Windows reinstalled',
        'hardware_upgraded' => 'Hardware upgraded',
        'computer_stolen_or_lost' => 'Computer stolen or lost',
        'other' => 'Other',
    ];

    protected $fillable = [
        'uuid',
        'correlation_id',
        'license_id',
        'shop_id',
        'old_device_id',
        'old_device_name_snapshot',
        'old_device_uid_snapshot',
        'requested_device_name',
        'requested_device_metadata',
        'transfer_type',
        'reason',
        'additional_notes',
        'supporting_document_path',
        'status',
        'is_emergency',
        'admin_override',
        'requested_at',
        'reviewed_at',
        'reviewed_by',
        'approval_note',
        'rejection_reason',
        'info_request_note',
        'completed_at',
        'new_device_id',
        'new_device_name_snapshot',
        'new_device_uid_snapshot',
        'authorization_token_hash',
        'authorization_expires_at',
        'authorization_used_at',
        'failed_activation_count',
        'last_activation_error',
        'last_failed_at',
    ];

    protected $hidden = [
        'authorization_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'requested_device_metadata' => 'array',
            'is_emergency' => 'boolean',
            'admin_override' => 'boolean',
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'completed_at' => 'datetime',
            'authorization_expires_at' => 'datetime',
            'authorization_used_at' => 'datetime',
            'last_failed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            if (empty($model->requested_at)) {
                $model->requested_at = now();
            }
        });
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function oldDevice(): BelongsTo
    {
        return $this->belongsTo(LicenseDevice::class, 'old_device_id');
    }

    public function newDevice(): BelongsTo
    {
        return $this->belongsTo(LicenseDevice::class, 'new_device_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst(str_replace('_', ' ', $this->reason));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->transfer_type] ?? ucfirst(str_replace('_', ' ', $this->transfer_type));
    }

    public function shortCode(): string
    {
        return 'TRF-' . strtoupper(substr($this->uuid, 0, 8));
    }
}
