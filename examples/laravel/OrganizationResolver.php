<?php

declare(strict_types=1);

namespace App\Security;

use Dalguard\TenantGuard\TenantResolver;
use Illuminate\Support\Facades\Auth;

final class OrganizationResolver implements TenantResolver
{
    public function current(): ?string
    {
        // This example assumes a single organization per authenticated member.
        $id = Auth::user()?->organization_id;

        return is_string($id) ? $id : null;
    }
}
