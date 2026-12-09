<?php

namespace App\Http\Controllers;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class CommerceCapacityController
{
    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled(), 404);

        $products = DB::table('commerce_products as p')->leftJoin('commerce_capacity as c', 'c.product_id', '=', 'p.id')
            ->whereNull('p.archived_at')->orderBy('p.name')->orderBy('p.id')
            ->get(['p.public_id', 'p.name', 'c.capacity', 'c.used', 'c.reserved'])
            ->map(fn ($row) => [
                'id' => $row->public_id, 'name' => $row->name,
                'capacity' => $row->capacity === null ? null : (int) $row->capacity,
                'used' => (int) $row->used, 'reserved' => (int) $row->reserved,
                'saveUrl' => route('filament.admin.studio.commerce.capacity.save', ['product' => $row->public_id]),
            ]);

        return Inertia::render('CommerceCapacity', StudioLayout::for($request->user(), 'commerce-capacity') + [
            'products' => $products, 'configurable' => (bool) config('clubarr.commerce_capacity'),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    public function save(Request $request, Product $product, CapacityReservations $capacity): RedirectResponse
    {
        $data = $request->validate(['capacity' => ['required', 'integer', 'min:0', 'max:2147483647']]);

        try {
            DB::transaction(function () use ($product, $capacity, $data): void {
                $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
                abort_unless($enabled === '1', 404);
                $fresh = Product::query()->lockForUpdate()->findOrFail($product->id);
                abort_unless($fresh->archived_at === null, 404);
                $capacity->setLimit($fresh, (int) $data['capacity']);
            });
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['capacity' => __($exception->getMessage())]);
        }
        Audit::log('commerce.capacity.changed', $product, ['capacity' => (int) $data['capacity']]);

        return back()->with('status', __('Capacity saved.'));
    }
}
