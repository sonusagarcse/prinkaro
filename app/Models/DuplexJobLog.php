<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplexJobLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'duplex_job_id',
        'pass_number',
        'status',
        'error_message',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function duplexJob(): BelongsTo
    {
        return $this->belongsTo(DuplexJob::class);
    }
}
