<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Safely merge any existing duplicate (shop_id, mobile) rows before adding the unique index
        $duplicates = DB::table('customers')
            ->select('shop_id', 'mobile', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->groupBy('shop_id', 'mobile')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicates as $dup) {
            $extraIds = DB::table('customers')
                ->where('shop_id', $dup->shop_id)
                ->where('mobile', $dup->mobile)
                ->where('id', '!=', $dup->keep_id)
                ->pluck('id')
                ->all();

            if (empty($extraIds)) {
                continue;
            }

            $keep = DB::table('customers')->where('id', $dup->keep_id)->first();
            $extras = DB::table('customers')->whereIn('id', $extraIds)->get();

            $name = $keep->name;
            $email = $keep->email;
            $totalOrders = (int) $keep->total_orders;
            $totalSpent = (float) $keep->total_spent;

            foreach ($extras as $ex) {
                if (empty($name) && !empty($ex->name)) {
                    $name = $ex->name;
                }
                if (empty($email) && !empty($ex->email)) {
                    $email = $ex->email;
                }
                $totalOrders += (int) $ex->total_orders;
                $totalSpent += (float) $ex->total_spent;
            }

            DB::table('orders')
                ->where('shop_id', $dup->shop_id)
                ->whereIn('customer_id', $extraIds)
                ->update(['customer_id' => $dup->keep_id]);

            DB::table('customers')
                ->where('id', $dup->keep_id)
                ->update([
                    'name' => $name,
                    'email' => $email,
                    'total_orders' => $totalOrders,
                    'total_spent' => $totalSpent,
                ]);

            DB::table('customers')->whereIn('id', $extraIds)->delete();
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['shop_id', 'mobile'], 'customers_shop_mobile_unique');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_shop_mobile_unique');
        });
    }
};
