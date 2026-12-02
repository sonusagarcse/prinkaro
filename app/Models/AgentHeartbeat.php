<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentHeartbeat extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'print_agent_id',
        'cpu_percent',
        'memory_percent',
        'active_jobs_count',
        'printers_snapshot',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'cpu_percent' => 'decimal:2',
            'memory_percent' => 'decimal:2',
            'printers_snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'print_agent_id');
    }
}
