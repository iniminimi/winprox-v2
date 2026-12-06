<?php

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPasskeyCredential;

it('bewaart meerdere passkeys per gebruiker, één per toestel', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    foreach (['Edge op Windows', 'Safari op iPad'] as $i => $label) {
        UserPasskeyCredential::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'credential_id' => 'cred-'.$i,
            'credential_public_key' => base64_encode('key'),
            'user_handle' => 'wp-user-'.$user->id,
            'device_label' => $label,
            'sign_count' => 0,
        ]);
    }

    expect($user->passkeyCredentials()->count())->toBe(2);
});
