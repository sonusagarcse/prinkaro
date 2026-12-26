<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('merchant_accounts', 'aadhaar_encrypted')) {
                $table->text('aadhaar_encrypted')->nullable()->after('pan_masked');
            }
            if (!Schema::hasColumn('merchant_accounts', 'aadhaar_masked')) {
                $table->string('aadhaar_masked', 20)->nullable()->after('aadhaar_encrypted');
            }
        });
    }

    public function down(): void
    {
        Schema::table('merchant_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('merchant_accounts', 'aadhaar_masked')) {
                $table->dropColumn('aadhaar_masked');
            }
            if (Schema::hasColumn('merchant_accounts', 'aadhaar_encrypted')) {
                $table->dropColumn('aadhaar_encrypted');
            }
        });
    }
};
