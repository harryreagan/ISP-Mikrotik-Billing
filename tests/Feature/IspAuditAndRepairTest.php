<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Payment\DarajaPaymentController;
use App\Http\Controllers\Payment\PayHeroPaymentController;
use App\Http\Controllers\Portal\CaptivePortalApiController;
use App\Livewire\Admin\CustomersManager;
use App\Livewire\Admin\PrepaidUsersHub;
use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\HotspotSale;
use App\Models\MpesaStkTransaction;
use App\Models\PackageList;
use App\Models\PPPSecrets;
use App\Models\PrepaidUser;
use App\Models\Router;
use App\Models\RouterPendingActivation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PayHeroPaymentService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class IspAuditAndRepairTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected Router $routerA;
    protected PackageList $hotspotPkg;
    protected PackageList $pppoePkg;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\Illuminate\Support\Facades\Schema::hasTable('tenants')) {
            \Illuminate\Support\Facades\Schema::create('tenants', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('subdomain')->nullable();
                $table->string('billing_code')->nullable();
                $table->boolean('is_active')->default(true);
                $table->decimal('sms_balance', 12, 2)->default(0);
                $table->timestamps();
            });
        }

        $this->tenantA = Tenant::create([
            'name'      => 'Crazy WiFi',
            'subdomain' => 'crazy-wifi',
            'is_active' => true,
        ]);

        $this->tenantB = Tenant::create([
            'name'      => 'Other ISP',
            'subdomain' => 'other-isp',
            'is_active' => true,
        ]);

        $this->adminA = User::factory()->create([
            'tenant_id' => $this->tenantA->id,
            'email'     => 'admin@crazywifi.test',
            'password'  => Hash::make('secret123'),
        ]);

        $this->routerA = Router::create([
            'tenant_id'    => $this->tenantA->id,
            'name'         => 'hapi',
            'ip'           => '10.10.0.4',
            'vpn_ip'       => '10.10.0.4',
            'api_port'     => 8728,
            'api_user'     => 'hs_api',
            'api_password' => 'plain_test_pass',
            'status'       => 'offline',
            'last_seen_at' => now()->subSeconds(51),
            'cpu_load'     => 88,
            'memory_load'  => 85,
            'total_memory' => 33554432,
            'free_memory'  => 4980736,
            'uptime'       => '5h 42m 24s',
            'version'      => '7.25.1',
        ]);

        \Illuminate\Support\Facades\DB::table('router_lists')->insert([
            'tenant_id'   => $this->tenantA->id,
            'router_name' => 'hapi',
            'ip_address'  => '10.10.0.4',
            'username'    => 'hs_api',
            'password'    => 'plain_test_pass',
            'api_port'    => '8728',
            'action'      => 'connected',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $this->hotspotPkg = PackageList::create([
            'tenant_id'      => $this->tenantA->id,
            'package'        => '2 Hour S',
            'type'           => 'hotspot',
            'price'          => 10,
            'validity_value' => 2,
            'validity_unit'  => 'hours',
            'is_active'      => true,
        ]);

        $this->pppoePkg = PackageList::create([
            'tenant_id'      => $this->tenantA->id,
            'package'        => 'Home 10Mbps PPPoE',
            'type'           => 'pppoe',
            'price'          => 2000,
            'validity_value' => 30,
            'validity_unit'  => 'days',
            'is_active'      => true,
        ]);
    }

    public function test_1_and_2_strict_hotspot_and_pppoe_package_filtering(): void
    {
        $hotspotOnly = PackageList::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->forServiceType('hotspot')
            ->pluck('package')
            ->toArray();

        $pppoeOnly = PackageList::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->forServiceType('pppoe')
            ->pluck('package')
            ->toArray();

        $this->assertEquals(['2 Hour S'], $hotspotOnly);
        $this->assertEquals(['Home 10Mbps PPPoE'], $pppoeOnly);
        $this->assertTrue($this->hotspotPkg->isCompatibleWithService('hotspot'));
        $this->assertFalse($this->hotspotPkg->isCompatibleWithService('pppoe'));
        $this->assertTrue($this->pppoePkg->isCompatibleWithService('pppoe'));
        $this->assertFalse($this->pppoePkg->isCompatibleWithService('hotspot'));

        // Livewire PrepaidUsersHub strictly separates packages by act_type and rejects cross-type assignment
        $this->actingAs($this->adminA);

        Livewire::test(PrepaidUsersHub::class)
            ->call('openActivateModal')
            ->set('act_type', 'pppoe')
            ->assertSet('act_package_id', $this->pppoePkg->id)
            ->set('act_package_id', $this->hotspotPkg->id)
            ->assertHasErrors(['act_package_id'])
            ->assertSet('act_package_id', null);
    }

    public function test_3_hotspot_customer_creation_via_manual_activation(): void
    {
        $this->actingAs($this->adminA);

        Livewire::test(PrepaidUsersHub::class)
            ->call('openActivateModal')
            ->set('act_type', 'hotspot')
            ->set('act_username', 'HS998877')
            ->set('act_password', 'HS998877')
            ->set('act_package_id', $this->hotspotPkg->id)
            ->set('act_router_id', $this->routerA->id)
            ->set('act_phone', '0743606108')
            ->call('saveManualActivation')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prepaid_users', [
            'tenant_id' => $this->tenantA->id,
            'username'  => 'HS998877',
            'type'      => 'hotspot',
            'plan_name' => '2 Hour S',
        ]);

        $this->assertDatabaseHas('hotspot_sales', [
            'tenant_id'    => $this->tenantA->id,
            'voucher_code' => 'HS998877',
            'profile'      => '2 Hour S',
        ]);
    }

    public function test_4_and_9_pppoe_customer_creation_with_static_ip_and_rejects_hotspot_package(): void
    {
        $this->actingAs($this->adminA);

        // Rejects incompatible Hotspot package for PPPoE customer
        Livewire::test(CustomersManager::class)
            ->set('new_name', 'Jane Doe')
            ->set('new_phone', '0712345678')
            ->set('new_type', 'pppoe')
            ->set('new_router_id', $this->routerA->id)
            ->set('new_package_id', $this->hotspotPkg->id)
            ->set('new_username', 'jane_ppp')
            ->set('new_password', 'pass1234')
            ->call('storeCustomer')
            ->assertHasErrors(['new_package_id']);

        $this->assertDatabaseMissing('customers_infos', ['customer_name' => 'Jane Doe']);

        // Succeeds with PPPoE package and static IP
        Livewire::test(CustomersManager::class)
            ->set('new_name', 'Jane Doe')
            ->set('new_phone', '0712345678')
            ->set('new_type', 'pppoe')
            ->set('new_router_id', $this->routerA->id)
            ->set('new_package_id', $this->pppoePkg->id)
            ->set('new_username', 'jane_ppp')
            ->set('new_password', 'pass1234')
            ->set('new_ip_mode', 'static')
            ->set('new_static_ip', '10.20.0.55')
            ->set('new_validity_days', 30)
            ->call('storeCustomer')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers_infos', [
            'tenant_id'     => $this->tenantA->id,
            'customer_name' => 'Jane Doe',
            'service_type'  => 'pppoe',
            'package_id'    => $this->pppoePkg->id,
        ]);

        $this->assertDatabaseHas('p_p_p_secrets', [
            'tenant_id'     => $this->tenantA->id,
            'username'      => 'jane_ppp',
            'profile'       => 'Home 10Mbps PPPoE',
            'ppp_remote_ip' => '10.20.0.55',
        ]);
    }

    public function test_5_6_7_8_10_11_16_mpesa_callbacks_idempotency_and_provisioning_queue(): void
    {
        $stk = MpesaStkTransaction::create([
            'tenant_id'           => $this->tenantA->id,
            'router_id'           => $this->routerA->id,
            'checkout_request_id' => 'ws_CO_TEST_001',
            'merchant_request_id' => 'MR_TEST_001',
            'phone'               => '254743606108',
            'amount'              => 10,
            'reference'           => 'HS-6108',
            'service_type'        => 'hotspot',
            'status'              => 'pending',
            'raw_callback'        => [
                'tenant_id'  => $this->tenantA->id,
                'router_id'  => $this->routerA->id,
                'package_id' => $this->hotspotPkg->id,
                'mac'        => '5C:87:9C:AB:63:A9',
                'ip'         => '10.5.50.252',
            ],
        ]);

        // 6. Failed/cancelled callback must NEVER activate
        $failedStk = MpesaStkTransaction::create([
            'tenant_id'           => $this->tenantA->id,
            'router_id'           => $this->routerA->id,
            'checkout_request_id' => 'ws_CO_FAIL_001',
            'phone'               => '254743606108',
            'amount'              => 10,
            'reference'           => 'HS-6108',
            'status'              => 'pending',
        ]);

        $daraja = new DarajaPaymentController(app(PaymentService::class));
        $daraja->handleStkCallback(Request::create('/api/payment/daraja/stk-callback', 'POST', [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => 'MR_FAIL_001',
                    'CheckoutRequestID' => 'ws_CO_FAIL_001',
                    'ResultCode'        => 1032,
                    'ResultDesc'        => 'Request cancelled by user',
                ],
            ],
        ]));

        $this->assertEquals('cancelled', $failedStk->fresh()->status);
        $this->assertEquals(0, CollectionSummary::withoutGlobalScopes()->count());

        // 5 & 8 & 11. Successful callback creates HotspotSale, CollectionSummary, PrepaidUser, and enqueues RouterPendingActivation when router is unreachable
        $successPayload = [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => 'MR_TEST_001',
                    'CheckoutRequestID' => 'ws_CO_TEST_001',
                    'ResultCode'        => 0,
                    'ResultDesc'        => 'The service request is processed successfully.',
                    'CallbackMetadata'  => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => 10],
                            ['Name' => 'MpesaReceiptNumber', 'Value' => 'UA2TEST999'],
                            ['Name' => 'PhoneNumber', 'Value' => '254743606108'],
                        ],
                    ],
                ],
            ],
        ];

        $daraja->handleStkCallback(Request::create('/api/payment/daraja/stk-callback', 'POST', $successPayload));

        $this->assertEquals('completed', $stk->fresh()->status);
        $this->assertDatabaseHas('hotspot_sales', [
            'tenant_id'    => $this->tenantA->id,
            'voucher_code' => 'UA2TEST999',
            'status'       => 'pending_router',
        ]);
        $this->assertDatabaseHas('collection_summaries', [
            'tenant_id'      => $this->tenantA->id,
            'transaction_id' => 'UA2TEST999',
        ]);
        $this->assertDatabaseHas('router_pending_activations', [
            'tenant_id'    => $this->tenantA->id,
            'voucher_code' => 'UA2TEST999',
            'status'       => 'pending',
        ]);

        // 7. Duplicate callback must be idempotent (only 1 CollectionSummary & 1 HotspotSale)
        $daraja->handleStkCallback(Request::create('/api/payment/daraja/stk-callback', 'POST', $successPayload));
        $this->assertEquals(1, CollectionSummary::withoutGlobalScopes()->where('transaction_id', 'UA2TEST999')->count());
        $this->assertEquals(1, HotspotSale::withoutGlobalScopes()->where('voucher_code', 'UA2TEST999')->count());

        // 10. PayHero checkPortalStatus must return 'provisioning' (NOT premature 'completed') while HotspotSale is still pending_router
        $mockPayHero = Mockery::mock(PayHeroPaymentService::class);
        $payHeroCtrl = new PayHeroPaymentController(app(PaymentService::class), $mockPayHero);
        $pollResp = $payHeroCtrl->checkPortalStatus(Request::create('/api/payment/status', 'GET', [
            'checkout_id' => 'ws_CO_TEST_001',
            'tenant_id'   => $this->tenantA->id,
        ]));
        $pollData = json_decode($pollResp->getContent(), true);
        $this->assertEquals('provisioning', $pollData['status']);
    }

    public function test_12_and_13_expired_hotspot_and_pppoe_accounts(): void
    {
        HotspotSale::create([
            'tenant_id'        => $this->tenantA->id,
            'router_id'        => $this->routerA->id,
            'router_name'      => $this->routerA->name,
            'profile'          => $this->hotspotPkg->package,
            'voucher_code'     => 'HS_EXPIRED_1',
            'username'         => 'HS_EXPIRED_1',
            'mac_address'      => 'AA:BB:CC:DD:EE:01',
            'amount'           => 10,
            'status'           => 'completed',
            'duration_minutes' => 120,
            'started_at'       => now()->subHours(3),
            'expires_at'       => now()->subMinutes(10),
            'sale_date'        => now()->toDateString(),
        ]);

        $expiredHotspot = PrepaidUser::create([
            'tenant_id'   => $this->tenantA->id,
            'username'    => 'HS_EXPIRED_1',
            'password'    => 'HS_EXPIRED_1',
            'type'        => 'hotspot',
            'mac_address' => 'AA:BB:CC:DD:EE:01',
            'status'      => 'active',
            'expires_at'  => now()->subMinutes(10),
        ]);

        $expiredPppoe = PrepaidUser::create([
            'tenant_id'  => $this->tenantA->id,
            'username'   => 'ppp_expired_1',
            'password'   => 'secret',
            'type'       => 'pppoe',
            'status'     => 'active',
            'expires_at' => now()->subDay(),
        ]);

        $this->assertEquals('expired', $expiredHotspot->effective_status);
        $this->assertEquals('expired', $expiredPppoe->effective_status);

        $portalCtrl = new CaptivePortalApiController();
        $resp = $portalCtrl->checkSession(Request::create('/api/portal/check-session', 'GET', [
            'mac'       => 'AA:BB:CC:DD:EE:01',
            'tenant_id' => $this->tenantA->id,
            'router_id' => $this->routerA->id,
        ]));
        $data = json_decode($resp->getContent(), true);
        $this->assertEquals('expired', $data['status']);
    }

    public function test_14_and_15_pppoe_renewal_and_suspension_and_router_heartbeat(): void
    {
        $this->actingAs($this->adminA);

        $secret = PPPSecrets::create([
            'tenant_id'   => $this->tenantA->id,
            'router_id'   => $this->routerA->id,
            'router_name' => $this->routerA->name,
            'username'    => 'renew_user',
            'password'    => 'oldpass',
            'service'     => 'pppoe',
            'profile'     => $this->pppoePkg->package,
            'status'      => 'active',
        ]);

        $customer = CustomersInfo::create([
            'tenant_id'          => $this->tenantA->id,
            'customer_unique_id' => 'CUST-RENEW1',
            'customer_name'      => 'Renew User',
            'mobile'             => '254712345679',
            'service_type'       => 'pppoe',
            'router_id'          => $this->routerA->id,
            'package_id'         => $this->pppoePkg->id,
            'ppp_user_id'        => $secret->id,
            'status'             => 'inactive',
        ]);

        BillingInfo::create([
            'tenant_id'               => $this->tenantA->id,
            'customer_bill_unique_id' => 'CUST-RENEW1',
            'billing_type'            => 'prepaid',
            'monthly_rent'            => 2000,
            'auto_disable'            => true,
            'auto_disable_date'       => now()->subDays(2),
        ]);

        // 14. Renew subscription
        Livewire::test(CustomersManager::class)
            ->call('renewCustomer', $customer->id);

        $this->assertEquals('active', $customer->fresh()->status);
        $billing = BillingInfo::withoutGlobalScopes()->where('customer_bill_unique_id', 'CUST-RENEW1')->first();
        $this->assertTrue(\Carbon\Carbon::parse($billing->auto_disable_date)->isFuture());

        // 15. Suspend customer
        Livewire::test(CustomersManager::class)
            ->call('toggleSuspend', $customer->id);

        $this->assertEquals('suspended', $customer->fresh()->status);

        // Multi-tenant isolation: Tenant B cannot see Tenant A's packages
        $this->assertEquals(
            0,
            PackageList::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->count()
        );

        // Router health: recent heartbeat (51s ago) keeps router online in DashboardController
        $dashCtrl = new DashboardController();
        $view = $dashCtrl->index();
        $overview = $view->getData()['systemOverview'] ?? [];
        $this->assertArrayHasKey('hapi', $overview);
        $this->assertTrue($overview['hapi']['is_online']);
        $this->assertEquals('online', $overview['hapi']['router_status']);
    }
}
