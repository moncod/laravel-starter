<?php

namespace App\Services\Auth;

interface IdentityTokenVerifier
{
    public function verify(string $provider, string $identityToken, ?string $nonce = null): ProviderIdentity;
}
