<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'hotspot_sales',
            'p_p_p_secrets',
            'customers_infos',
            'billing_infos',
            'collection_summaries',
            'mpesa_stk_transactions',
            'package_lists',
            'prepaid_users',
            'routers',
            'router_lists',
            'router_pending_activations',
            'unmatched_payments',
        ];

        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'tenant_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->unsignedBigInteger('tenant_id')->default(1)->index();
                });
            }
        }

        if (Schema::hasTable('p_p_p_secrets') && !Schema::hasColumn('p_p_p_secrets', 'router_id')) {
            Schema::table('p_p_p_secrets', function (Blueprint $table) {
                $table->unsignedBigInteger('router_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        //
    }
};
