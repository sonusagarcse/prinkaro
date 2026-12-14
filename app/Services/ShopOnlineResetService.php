<?php

namespace App\Services;

use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\FinancialAuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentTransfer;
use App\Models\QuotaUsageMonthly;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\SettlementItem;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ShopOnlineResetService
{
    public const CONFIRMATION_EMAIL = 'sonusagarpoly@gmail.com';
    private const OTP_TTL_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    /**
     * @return array{online_orders_count: int, online_revenue_total: float, payments_count: int, settlements_count: int}
     */
    public function getPreviewSummary(Shop $shop): array
    {
        return [
            'online_orders_count' => Order::where('shop_id', $shop->id)->where('payment_mode', 'online')->count(),
            'online_revenue_total' => (float) ShopRevenueEntry::where('shop_id', $shop->id)->where('payment_mode', 'online')->sum('amount'),
            'payments_count' => Payment::where('shop_id', $shop->id)->count(),
            'settlements_count' => Settlement::where('shop_id', $shop->id)->count(),
        ];
    }

    /**
     * @return array{recipient: string, expires_in_minutes: int, summary: array<string, mixed>}
     */
    public function sendResetOtp(Shop $shop, User $actor): array
    {
        $isFaked = Mail::getFacadeRoot() instanceof MailFake;
        if (!SiteSettingsService::isMailConfigured() && !$isFaked) {
            throw new RuntimeException('SMTP email is not configured/enabled in Admin Settings. Please configure SMTP first.');
        }

        SiteSettingsService::syncRuntimeMailConfig(true);

        $otp = (string) random_int(100000, 999999);
        $summary = $this->getPreviewSummary($shop);

        Cache::put($this->cacheKey($actor->id, $shop->id), [
            'hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp,
        ], now()->addMinutes(self::OTP_TTL_MINUTES));

        $brandName = SiteSettingsService::brandName();

        Mail::to(self::CONFIRMATION_EMAIL)->send(new SystemNotificationMail(
            emailSubject: "{$brandName} — Shop Online Reset OTP ({$otp})",
            heading: 'Confirm Online Transaction Reset',
            introLine: "Admin {$actor->name} requested to reset all online customer transaction records for shop '{$shop->name}'. Use the OTP below to confirm this action.",
            details: [
                'Shop Name' => "{$shop->name} (#{$shop->id})",
                'Shop Slug' => $shop->slug,
                'Online Orders' => (string) $summary['online_orders_count'],
                'Online Revenue' => '₹' . number_format((float) $summary['online_revenue_total'], 2),
                'Verification OTP' => $otp,
                'Valid For' => self::OTP_TTL_MINUTES . ' minutes',
            ],
            outroLine: 'Cash orders, printers, agent license, KYC, and pricing rules will remain untouched. If you did not request this, ignore this email.',
            badgeText: 'Security OTP',
        ));

        AuditLog::record('admin.shop.online_reset_otp_sent', $actor, $shop, null, [
            'recipient' => self::CONFIRMATION_EMAIL,
            'summary' => $summary,
        ]);

        return [
            'recipient' => self::CONFIRMATION_EMAIL,
            'expires_in_minutes' => self::OTP_TTL_MINUTES,
            'summary' => $summary,
        ];
    }

    /**
     * @return array{deleted_orders: int, deleted_payments: int, deleted_revenue_entries: int, deleted_settlements: int, deleted_documents: int}
     */
    public function verifyAndResetOnlineRecords(
        Shop $shop,
        User $actor,
        string $otp,
        string $reason,
        ?Request $request = null
    ): array {
        $key = $this->cacheKey($actor->id, $shop->id);
        $payload = Cache::get($key);

        if (!is_array($payload) || empty($payload['hash']) || now()->timestamp > (int) ($payload['expires_at'] ?? 0)) {
            Cache::forget($key);
            throw ValidationException::withMessages([
                'otp' => 'OTP has expired or was not requested. Please send a new OTP to ' . self::CONFIRMATION_EMAIL . '.',
            ]);
        }

        $attempts = (int) ($payload['attempts'] ?? 0) + 1;
        if ($attempts > self::MAX_ATTEMPTS) {
            Cache::forget($key);
            throw ValidationException::withMessages([
                'otp' => 'Too many invalid OTP attempts. Please request a fresh OTP.',
            ]);
        }

        if (!Hash::check(trim($otp), (string) $payload['hash'])) {
            $payload['attempts'] = $attempts;
            Cache::put($key, $payload, now()->addMinutes(self::OTP_TTL_MINUTES));
            throw ValidationException::withMessages([
                'otp' => 'Invalid OTP code. Please check ' . self::CONFIRMATION_EMAIL . ' and try again.',
            ]);
        }

        Cache::forget($key);

        $filePathsToDelete = [];

        $result = DB::transaction(function () use ($shop, $actor, $reason, $request, &$filePathsToDelete) {
            Shop::lockForUpdate()->findOrFail($shop->id);

            $onlineOrderIds = Order::where('shop_id', $shop->id)
                ->where('payment_mode', 'online')
                ->pluck('id')
                ->all();

            $candidateDocIds = !empty($onlineOrderIds)
                ? OrderItem::whereIn('order_id', $onlineOrderIds)->whereNotNull('document_id')->pluck('document_id')->unique()->values()->all()
                : [];

            $deletedRevenue = ShopRevenueEntry::where('shop_id', $shop->id)
                ->where(function ($q) use ($onlineOrderIds) {
                    $q->where('payment_mode', 'online');
                    if (!empty($onlineOrderIds)) {
                        $q->orWhereIn('order_id', $onlineOrderIds);
                    }
                })
                ->delete();

            $settlementIds = Settlement::where('shop_id', $shop->id)->pluck('id')->all();
            if (!empty($settlementIds)) {
                SettlementItem::whereIn('settlement_id', $settlementIds)->delete();
            }
            $deletedSettlements = Settlement::where('shop_id', $shop->id)->delete();

            PaymentTransfer::where('shop_id', $shop->id)->delete();
            Refund::where('shop_id', $shop->id)->delete();
            $deletedPayments = Payment::where('shop_id', $shop->id)->delete();
            Transaction::where('shop_id', $shop->id)->delete();

            if (!empty($onlineOrderIds)) {
                Invoice::where('shop_id', $shop->id)->whereIn('order_id', $onlineOrderIds)->delete();
            }

            $deletedOrders = !empty($onlineOrderIds)
                ? Order::where('shop_id', $shop->id)->whereIn('id', $onlineOrderIds)->delete()
                : 0;

            $deletedDocuments = 0;
            if (!empty($candidateDocIds)) {
                $stillReferencedDocIds = OrderItem::whereIn('document_id', $candidateDocIds)->pluck('document_id')->all();
                $orphanDocIds = array_values(array_diff($candidateDocIds, $stillReferencedDocIds));
                if (!empty($orphanDocIds)) {
                    $docs = Document::withTrashed()->where('shop_id', $shop->id)->whereIn('id', $orphanDocIds)->get();
                    foreach ($docs as $doc) {
                        if (!empty($doc->stored_path)) {
                            $filePathsToDelete[] = $doc->stored_path;
                        }
                        if (!empty($doc->rendered_pdf_path)) {
                            $filePathsToDelete[] = $doc->rendered_pdf_path;
                        }
                        $doc->forceDelete();
                        $deletedDocuments++;
                    }
                }
            }

            // Recalculate current month quota using remaining (non-online / cash) orders only
            $remainingMonthOrders = Order::where('shop_id', $shop->id)
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->count();
            QuotaUsageMonthly::where('shop_id', $shop->id)
                ->where('year_month', now()->format('Y-m'))
                ->update(['orders_count' => $remainingMonthOrders]);

            $summary = [
                'deleted_orders' => $deletedOrders,
                'deleted_payments' => $deletedPayments,
                'deleted_revenue_entries' => $deletedRevenue,
                'deleted_settlements' => $deletedSettlements,
                'deleted_documents' => $deletedDocuments,
            ];

            AuditLog::record('admin.shop.online_transactions_reset', $actor, $shop, null, array_merge($summary, [
                'reason' => $reason,
                'otp_verified_email' => self::CONFIRMATION_EMAIL,
            ]), $request);

            FinancialAuditLog::record('admin.shop.online_transactions_reset', $shop->id, $actor->id, null, null, array_merge($summary, [
                'reason' => $reason,
                'otp_verified_email' => self::CONFIRMATION_EMAIL,
            ]));

            return $summary;
        });

        foreach (array_unique($filePathsToDelete) as $path) {
            try {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            } catch (\Throwable) {
                // Best-effort file cleanup
            }
        }

        return $result;
    }

    private function cacheKey(int $adminId, int $shopId): string
    {
        return "admin_reset_online_otp:{$adminId}:{$shopId}";
    }
}
