<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'print_code')) {
            return;
        }

        $indexes = Schema::getIndexes('orders');
        $hasGlobalUnique = false;
        $hasShopCompositeUnique = false;

        foreach ($indexes as $idx) {
            $cols = $idx['columns'] ?? [];
            $isUnique = (bool) ($idx['unique'] ?? false);
            if ($isUnique && $cols === ['print_code']) {
                $hasGlobalUnique = $idx['name'];
            }
            if ($isUnique && $cols === ['shop_id', 'print_code']) {
                $hasShopCompositeUnique = true;
            }
        }

        Schema::table('orders', function (Blueprint $table) use ($hasGlobalUnique, $hasShopCompositeUnique): void {
            if ($hasGlobalUnique) {
                $table->dropUnique($hasGlobalUnique);
            }
            if (!$hasShopCompositeUnique) {
                $table->unique(['shop_id', 'print_code'], 'orders_shop_print_code_unique');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'print_code')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_shop_print_code_unique');
            $table->unique('print_code', 'orders_print_code_unique');
        });
    }
};
