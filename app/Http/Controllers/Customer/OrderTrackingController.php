<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    public function show(string $orderNumber): View
    {
        $order = Order::with(['shop', 'customer', 'items.document', 'items.settings', 'payments', 'invoice', 'printJobs.printer'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return view('customer.order-tracking', compact('order'));
    }

    public function saveCustomerDetails(Request $request, string $orderNumber): JsonResponse
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'min:7', 'max:20', 'regex:/^[0-9+\-\s]+$/'],
            'email' => ['nullable', 'email', 'max:180'],
        ], [
            'name.required' => 'Please enter your name.',
            'mobile.required' => 'Please enter your mobile number.',
            'mobile.regex' => 'Please enter a valid mobile number.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $cleanName = trim((string) $validated['name']);
        $cleanMobile = preg_replace('/\D+/', '', (string) $validated['mobile']) ?? '';
        if (strlen($cleanMobile) < 7 || strlen($cleanMobile) > 15) {
            return response()->json([
                'success' => false,
                'message' => 'Please enter a valid mobile number.',
            ], 422);
        }
        $cleanEmail = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? strtolower(trim((string) $validated['email']))
            : null;

        $wasUnlinked = $order->customer_id === null;

        $customer = null;
        if ($order->customer_id) {
            $customer = Customer::where('shop_id', $order->shop_id)
                ->where('id', $order->customer_id)
                ->first();
        }

        if (!$customer) {
            $customer = Customer::where('shop_id', $order->shop_id)
                ->where('mobile', $cleanMobile)
                ->first();
        }

        if ($customer) {
            $customer->update([
                'name' => $cleanName,
                'mobile' => $cleanMobile,
                'email' => $cleanEmail ?? $customer->email,
            ]);
            if ($wasUnlinked && (int) $order->customer_id !== (int) $customer->id) {
                $customer->increment('total_orders');
                $customer->increment('total_spent', (float) $order->total_amount);
            }
        } else {
            try {
                $customer = Customer::create([
                    'shop_id' => $order->shop_id,
                    'name' => $cleanName,
                    'mobile' => $cleanMobile,
                    'email' => $cleanEmail,
                    'total_orders' => 1,
                    'total_spent' => (float) $order->total_amount,
                ]);
            } catch (\Illuminate\Database\QueryException) {
                $customer = Customer::where('shop_id', $order->shop_id)
                    ->where('mobile', $cleanMobile)
                    ->firstOrFail();
                $customer->update([
                    'name' => $cleanName,
                    'email' => $cleanEmail ?? $customer->email,
                ]);
                if ($wasUnlinked) {
                    $customer->increment('total_orders');
                    $customer->increment('total_spent', (float) $order->total_amount);
                }
            }
        }

        if ((int) $order->customer_id !== (int) $customer->id) {
            $order->update(['customer_id' => $customer->id]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thank you! Your details have been saved successfully.',
            'customer' => [
                'name' => $customer->name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
            ],
        ]);
    }
}
