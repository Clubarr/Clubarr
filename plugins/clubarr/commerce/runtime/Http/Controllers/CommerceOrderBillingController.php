<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Orders\Order;
use App\Models\AuditLog;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class CommerceOrderBillingController
{
    /** Explicit reveal only; never included in the Inertia order list or history. */
    public function show(Request $request, Order $order, CommerceMode $mode): JsonResponse
    {
        abort_unless($mode->enabled(), 404);
        abort_unless(AdminRole::can($request->user(), Permission::COMMERCE_VIEW), 403);
        if (! AdminRole::full($request->user())) {
            abort_unless($order->buyer !== null && ! $order->buyer->is_admin, 404);
        }

        // Do not release personal data if recording the access fails.
        $billing = Arr::only($order->billing_snapshot, ['name', 'company', 'address', 'country', 'vat_id', 'anonymized']);
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'commerce.sensitive_data.viewed',
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
            'meta' => ['section' => 'order_billing'],
        ]);

        return response()->json(['billing' => $billing])->header('Cache-Control', 'private, no-store');
    }
}
