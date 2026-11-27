<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // درگاه پرداخت آنلاین: شناسه اختیار (authority) و نام درگاه
        Schema::table('payments', function (Blueprint $table) {
            $table->string('authority', 120)->nullable()->after('reference');
            $table->string('gateway', 20)->nullable()->after('authority');
            $table->string('gateway_ref', 120)->nullable()->after('gateway'); // شماره پیگیری درگاه
            $table->string('failure_reason', 300)->nullable()->after('refund_note');

            $table->index('authority');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['authority']);
            $table->dropColumn(['authority', 'gateway', 'gateway_ref', 'failure_reason']);
        });
    }
};
