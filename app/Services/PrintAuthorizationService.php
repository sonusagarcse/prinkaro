<?php

namespace App\Services;

use App\Models\License;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

class PrintAuthorizationService
{
    public function assertOrderAuthorizedForPrint(Order $order, ?Shop $shop = null, ?License $license = null, ?PrintJob $job = null): void
    {
        $shop = $shop ?? $order->shop;
        if (!$shop || $shop->status !== Shop::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['order' => 'Shop account is inactive or suspended.']);
        }

        if ($order->approval_status === Order::APPROVAL_REJECTED || $order->status === 'rejected') {
            throw ValidationException::withMessages(['order' => 'Rejected orders cannot be printed.']);
        }

        if (in_array($order->status, ['cancelled', 'refunded', 'failed'], true)) {
            throw ValidationException::withMessages(['order' => "Order in {$order->status} status cannot be printed."]);
        }

        $hasDocument = ($job && $job->document_id !== null) || $order->items()->whereHas('document')->exists();
        if (!$hasDocument) {
            throw ValidationException::withMessages(['order' => 'Order has no valid document attached.']);
        }

        $mode = $order->payment_mode ?: Order::MODE_ONLINE;
        if ($mode === Order::MODE_CASH) {
            if (
                $order->payment_status !== 'paid'
                || $order->payment_method !== 'cash'
                || $order->cash_received_at === null
                || $order->cash_received_by === null
                || $order->approval_status !== Order::APPROVAL_APPROVED
                || $order->approved_by === null
                || !$order->print_authorized
            ) {
                throw ValidationException::withMessages([
                    'order' => 'Cash order is not authorized for printing until cash is received and approved by shopkeeper.',
                ]);
            }
        } else {
            if ($order->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'order' => 'Online order payment is not verified.',
                ]);
            }
            if (!$order->print_authorized && $order->status !== 'paid') {
                throw ValidationException::withMessages([
                    'order' => 'Online order is not authorized for print dispatch.',
                ]);
            }
        }

        // Enforce active license if provided or present for shop
        $quotaService = app(PlanQuotaService::class);
        $quotaService->assertShopLicenseAllowsOrders($shop);
        $activeLicense = $license ?? $quotaService->activeLicenseForShop($shop);
        if ($license !== null && (!$license->isValidForUse() || $license->status !== License::STATUS_ACTIVE)) {
            throw ValidationException::withMessages(['license' => 'Shop license is expired, suspended, or revoked.']);
        }
        if ($activeLicense && $activeLicense->isExpired()) {
            throw ValidationException::withMessages(['license' => 'Shop license has expired.']);
        }
    }

    public function isOrderAuthorizedForPrint(Order $order, ?Shop $shop = null, ?License $license = null, ?PrintJob $job = null): bool
    {
        try {
            $this->assertOrderAuthorizedForPrint($order, $shop, $license, $job);
            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function canDispatchPrintJob(PrintJob $job, ?License $license = null): bool
    {
        if (!$job->order || !$job->document || !$job->shop) {
            return false;
        }

        if ((int) $job->shop_id !== (int) $job->order->shop_id) {
            return false;
        }

        return $this->isOrderAuthorizedForPrint($job->order, $job->shop, $license, $job);
    }
}
