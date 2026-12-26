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

    public const UPLOAD_LIMIT_DEFAULTS = [
        'standard' => ['key' => 'max_upload_mb_standard', 'default' => 25, 'label' => 'Standard PDF / Image'],
        'macro' => ['key' => 'max_upload_mb_macro', 'default' => 10, 'label' => 'Macro Print'],
        'passport' => ['key' => 'max_upload_mb_passport', 'default' => 25, 'label' => 'Passport Photo'],
        'id_card' => ['key' => 'max_upload_mb_id_card', 'default' => 10, 'label' => 'Aadhar / PAN (ID Card)'],
    ];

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

    /**
     * Resolve max upload limit in MB for a given customer print mode.
     */
    public static function getMaxUploadMb(string $mode = 'standard'): int
    {
        $normalized = match (strtolower(trim($mode))) {
            'pdf', 'standard' => 'standard',
            'macro', 'macro_print' => 'macro',
            'passport', 'passport_photo' => 'passport',
            'id_card', 'id-card', 'aadhar_pan' => 'id_card',
            default => 'standard',
        };

        $cfg = self::UPLOAD_LIMIT_DEFAULTS[$normalized];
        $raw = self::getValue($cfg['key']);
        if ($raw === null || !is_numeric($raw) || (int) $raw < 1) {
            return (int) $cfg['default'];
        }

        return max(1, min(100, (int) $raw));
    }

    /**
     * Get all configured per-mode upload limits in MB using a single query.
     *
     * @return array<string, int>
     */
    public static function getAllMaxUploadLimits(): array
    {
        $keys = array_column(self::UPLOAD_LIMIT_DEFAULTS, 'key');
        $rows = self::whereIn('key', $keys)->pluck('value', 'key');

        $limits = [];
        foreach (self::UPLOAD_LIMIT_DEFAULTS as $mode => $cfg) {
            $raw = $rows[$cfg['key']] ?? null;
            if ($raw === null || !is_numeric($raw) || (int) $raw < 1) {
                $limits[$mode] = (int) $cfg['default'];
            } else {
                $limits[$mode] = max(1, min(100, (int) $raw));
            }
        }

        return $limits;
    }
}
