<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('routers')) {
            Schema::create('routers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('name')->nullable();
                $table->string('type')->nullable();
                $table->string('ip')->nullable();
                $table->string('vpn_ip')->nullable();
                $table->string('last_known_ip')->nullable();
                $table->integer('api_port')->default(8728);
                $table->string('api_user')->nullable();
                $table->text('api_password')->nullable();
                $table->string('username')->nullable();
                $table->text('password')->nullable();
                $table->string('status')->default('offline');
                $table->string('action')->nullable();
                $table->string('model')->nullable();
                $table->string('board')->nullable();
                $table->string('architecture')->nullable();
                $table->string('version')->nullable();
                $table->string('uptime')->nullable();
                $table->integer('cpu_load')->default(0);
                $table->integer('memory_load')->default(0);
                $table->bigInteger('total_memory')->default(0);
                $table->bigInteger('free_memory')->default(0);
                $table->string('location')->nullable();
                $table->string('serial_number')->nullable();
                $table->json('port_roles')->nullable();
                $table->boolean('is_test')->default(false);
                $table->boolean('vpn_capable')->default(true);
                $table->string('wg_private_key')->nullable();
                $table->string('wg_public_key')->nullable();
                $table->string('radius_secret')->nullable();
                $table->text('provision_token_hash')->nullable();
                $table->timestamp('provision_token_expires_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('last_polled_at')->nullable();
                $table->timestamp('last_successful_sync_at')->nullable();
                $table->timestamp('vpn_connected_at')->nullable();
                $table->timestamp('provisioned_at')->nullable();
                $table->timestamp('network_changed_at')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        Schema::table('routers', function (Blueprint $table) {
            if (!Schema::hasColumn('routers', 'ssh_port')) {
                $table->integer('ssh_port')->default(22)->after('api_port');
            }
            if (!Schema::hasColumn('routers', 'connection_type')) {
                $table->string('connection_type', 32)->default('wireguard')->after('type');
            }
            if (!Schema::hasColumn('routers', 'lan_interface')) {
                $table->string('lan_interface', 64)->default('ether2')->after('connection_type');
            }
            if (!Schema::hasColumn('routers', 'wan_interface')) {
                $table->string('wan_interface', 64)->default('ether1')->after('lan_interface');
            }
            if (!Schema::hasColumn('routers', 'hotspot_subnet')) {
                $table->string('hotspot_subnet', 64)->default('10.5.50.0/24')->after('wan_interface');
            }
            if (!Schema::hasColumn('routers', 'pppoe_pool')) {
                $table->string('pppoe_pool', 64)->default('10.0.0.0/24')->after('hotspot_subnet');
            }
            if (!Schema::hasColumn('routers', 'services')) {
                $table->json('services')->nullable()->after('pppoe_pool');
            }
        });
    }

    public function down(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $cols = ['ssh_port', 'connection_type', 'lan_interface', 'wan_interface', 'hotspot_subnet', 'pppoe_pool', 'services'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('routers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

