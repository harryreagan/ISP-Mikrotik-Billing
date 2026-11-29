<?php

namespace App\Http\Middleware;

use App\Services\Tenant\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    /**
     * Handle an incoming request.
     * Guarantees that every authenticated non-superadmin user has a dedicated, persisted tenant_id
     * and sets both the session and in-memory TenantContext to enforce strict multi-tenant isolation.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();

            if (TenantContext::isSuperAdmin($user)) {
                // If super admin is impersonating, lock TenantContext to the impersonated tenant
                $impersonated = session('impersonated_tenant_id') ?: session('tenant_id');
                if (!empty($impersonated)) {
                    TenantContext::setTenantId((int) $impersonated);
                }
            } else {
                // Regular ISP admin / user: MUST have an assigned tenant_id
                if (empty($user->tenant_id)) {
                    // 1. Try to find an existing tenant created for this user
                    $tenant = DB::table('tenants')
                        ->where('subdomain', 'like', "%-{$user->id}")
                        ->orderBy('id', 'desc')
                        ->first();

                    if ($tenant) {
                        $tId = (int) $tenant->id;
                    } else {
                        // 2. Auto-provision an isolated tenant
                        $bizName = ($user->name ?: 'ISP') . ' Networks';
                        $subdomain = Str::slug($bizName) . '-' . $user->id;
                        $billingCode = strtoupper(Str::random(6));

                        $tId = DB::table('tenants')->insertGetId([
                            'name'         => $bizName,
                            'subdomain'    => $subdomain,
                            'billing_code' => $billingCode,
                            'country'      => 'Kenya',
                            'county'       => 'Nairobi',
                            'is_active'    => 1,
                            'sms_balance'  => 20.00,
                            'created_at'   => now(),
                            'updated_at'   => now(),
                        ]);

                        try {
                            DB::table('sms_wallets')->insert([
                                'tenant_id'             => $tId,
                                'balance'               => 20.00,
                                'low_balance_threshold' => 50.00,
                                'created_at'            => now(),
                                'updated_at'            => now(),
                            ]);
                        } catch (\Throwable $e) {}
                    }

                    // Directly update the DB and the in-memory user instance
                    DB::table('users')->where('id', $user->id)->update(['tenant_id' => $tId]);
                    $user->tenant_id = $tId;
                }

                session(['tenant_id' => (int) $user->tenant_id]);
                TenantContext::setTenantId((int) $user->tenant_id);
            }
        }

        return $next($request);
    }
}
