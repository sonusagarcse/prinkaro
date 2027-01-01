<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopSetting extends Model
{
    protected $fillable = [
        'shop_id',
        'default_printer_id',
        'auto_approve_jobs',
        'auto_print_enabled',
        'online_payment_enabled',
        'cash_payment_enabled',
        'payment_voice_alert_enabled',
        'portrait_duplex_edge',
        'landscape_duplex_edge',
        'allow_single_side',
        'allow_double_side',
        'allow_customer_duplex_override',
        'hide_unsupported_options',
        'default_print_mode',
        'passport_photo_enabled',
        'passport_config',
        'max_file_size_mb',
        'retention_hours',
        'minimum_order_amount',
        'currency',
        'timezone',
        'tax_percentage',
        'max_copies',
    ];

    protected function casts(): array
    {
        return [
            'auto_approve_jobs' => 'boolean',
            'auto_print_enabled' => 'boolean',
            'online_payment_enabled' => 'boolean',
            'cash_payment_enabled' => 'boolean',
            'payment_voice_alert_enabled' => 'boolean',
            'allow_single_side' => 'boolean',
            'allow_double_side' => 'boolean',
            'allow_customer_duplex_override' => 'boolean',
            'hide_unsupported_options' => 'boolean',
            'passport_photo_enabled' => 'boolean',
            'passport_config' => 'array',
            'minimum_order_amount' => 'decimal:2',
            'tax_percentage' => 'decimal:2',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultPassportConfig(): array
    {
        return [
            'enabled_sizes' => ['A4'],
            'counts_by_size' => [
                'A4' => [6, 12, 18, 24, 30, 36, 42],
                'A3' => [],
                '4x6' => [],
            ],
            'photos_per_row' => 6,
            'photos_per_row_by_size' => [
                'A4' => 6,
                '4x6' => 4,
            ],
            'photo_width_mm' => 35,
            'photo_height_mm' => 45,
            'dpi' => 300,
            'spacing_mm' => 2,
            'margin_mm' => 3,
            'cutting_gap_mm' => 2,
            'crop_mode' => 'center_cover',
            'price_per_sheet' => [
                'A4' => 30.00,
                'A3' => 60.00,
                '4x6' => 20.00,
            ],
            'passport_printer_exclusive' => false,
            'passport_confirm_before_print' => false,
        ];
    }

    public function isPassportPrinterExclusive(): bool
    {
        $cfg = $this->effectivePassportConfig();
        return !empty($cfg['passport_printer_exclusive']) && (int) ($cfg['passport_printer_id'] ?? 0) > 0;
    }

    public function requiresPassportPaperConfirmation(): bool
    {
        $cfg = $this->effectivePassportConfig();
        return !empty($cfg['passport_confirm_before_print']);
    }

    /**
     * @return array<string, mixed>
     */
    public function effectivePassportConfig(): array
    {
        $defaults = self::defaultPassportConfig();
        $custom = is_array($this->passport_config) ? $this->passport_config : [];

        $merged = array_replace_recursive($defaults, $custom);
        if (isset($custom['enabled_sizes']) && is_array($custom['enabled_sizes'])) {
            $merged['enabled_sizes'] = array_values($custom['enabled_sizes']);
        }
        if (isset($custom['counts_by_size']) && is_array($custom['counts_by_size'])) {
            foreach (['A4', 'A3', '4x6'] as $sizeKey) {
                if (array_key_exists($sizeKey, $custom['counts_by_size']) && is_array($custom['counts_by_size'][$sizeKey])) {
                    $merged['counts_by_size'][$sizeKey] = array_values($custom['counts_by_size'][$sizeKey]);
                }
            }
        }

        return $merged;
    }

    /**
     * @return list<string>
     */
    public function enabledPaymentModes(): array
    {
        $modes = [];
        if ($this->online_payment_enabled ?? true) {
            $modes[] = 'online';
        }
        if ($this->cash_payment_enabled ?? false) {
            $modes[] = 'cash';
        }

        return $modes;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
