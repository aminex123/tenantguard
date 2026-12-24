<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Invoice;
use Dalguard\TenantGuard\{TenantGuard, Unavailable};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class InvoiceController
{
    public function show(Invoice $invoice, TenantGuard $guard): JsonResponse
    {
        Gate::authorize('view', $invoice);
        try {
            $guard->authorize(
                resource: 'invoice',
                ownerTenantId: $invoice->organization_id,
                action: 'read',
            );
        } catch (Unavailable) {
            abort(503, 'Authorization unavailable');
        }

        return response()->json($invoice->only(['id', 'total_cents']));
    }
}
