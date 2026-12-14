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

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'document_id');
    }

    /**
     * Generate a stateless HMAC proof token binding this document to its uploader session.
     */
    public function uploadToken(): string
    {
        return hash_hmac(
            'sha256',
            "doc:{$this->id}:{$this->shop_id}:{$this->file_hash}",
            (string) config('app.key')
        );
    }

    public function verifyUploadToken(?string $token): bool
    {
        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($this->uploadToken(), trim($token));
    }
}
