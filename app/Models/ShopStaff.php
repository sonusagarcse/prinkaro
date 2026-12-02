<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopStaff extends Model
{
    protected $table = 'shop_staff';

    protected $fillable = [
        'shop_id',
        'user_id',
        'role_id',
        'is_active',
        'permissions_override',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'permissions_override' => 'array',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
