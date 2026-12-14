<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
        'is_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = self::where('key', $key)->first();
        if (!$setting || $setting->value === null) {
            return $default;
        }

        return $setting->is_encrypted ? Crypt::decryptString($setting->value) : $setting->value;
    }

    public static function setValue(string $key, mixed $value, string $group = 'general', bool $encrypt = false): self
    {
        $stored = $encrypt && $value !== null ? Crypt::encryptString((string) $value) : ($value !== null ? (string) $value : null);

        return self::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'group' => $group,
                'is_encrypted' => $encrypt,
            ]
        );
    }

    /**
     * Get document retention period in minutes (defaults to 60 minutes / 1 hour).
     */
    public static function getDocumentRetentionMinutes(): int
    {
        $minutes = self::getValue('file_retention_minutes');
        if ($minutes !== null && (int) $minutes >= 1) {
            return (int) $minutes;
        }

        $hours = max(1, (int) self::getValue('file_retention_hours', 1));
        return $hours * 60;
    }
}
