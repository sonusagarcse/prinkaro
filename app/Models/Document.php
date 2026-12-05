<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'shop_id',
        'customer_id',
        'original_name',
        'stored_path',
        'rendered_pdf_path',
        'mime_type',
        'source_file_type',
        'file_size_bytes',
        'file_hash',
        'page_count',
        'orientation_summary',
        'page_orientations',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'page_orientations' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function processingLogs(): HasMany
    {
        return $this->hasMany(DocumentProcessingLog::class);
    }
}
