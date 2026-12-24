<?php

declare(strict_types=1);

namespace Dalguard\TenantGuard;

interface TenantResolver
{
    public function current(): ?string;
}
