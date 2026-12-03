<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\ValidPhoneDigits;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'mobile' => ['nullable', 'string', 'max:20', new ValidPhoneDigits],
            'address' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'mimes:jpg,jpeg,png', 'max:1024'],
        ])->validateWithBag('updateProfileInformation');

        if (isset($input['photo'])) {
            $user->updateProfilePhoto($input['photo']);
        }

        if ($input['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $input);
        } else {
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
                'mobile' => $input['mobile'] ?? null,
                'address' => $input['address'] ?? null,
            ])->save();
        }

        // Reflect name/email updates to Tenant & Super Admin Hub if applicable
        try {
            $tenant = null;
            if ($user->tenant_id) {
                $tenant = \App\Models\Tenant::find($user->tenant_id);
                if ($tenant && (empty($tenant->email) || strtolower($tenant->email) === strtolower($user->email))) {
                    $tenant->update(['name' => $input['name'], 'email' => $input['email']]);
                }
            }
            if (config('hub.enabled') && config('hub.key')) {
                app(\App\Services\HubConnector\HubSyncService::class)->sendHeartbeat([
                    'tenant_id'    => $user->tenant_id,
                    'name'         => $tenant?->name ?? $input['name'],
                    'contact_name' => $input['name'],
                    'email'        => $input['email'],
                ]);
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  array<string, string>  $input
     */
    protected function updateVerifiedUser(User $user, array $input): void
    {
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'mobile' => $input['mobile'] ?? null,
            'address' => $input['address'] ?? null,
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
