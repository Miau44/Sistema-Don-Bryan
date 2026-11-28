<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\CashReceiptPendingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashReceiptPendingController extends Controller
{
    public function __invoke(Request $request, CashReceiptPendingService $pending): View
    {
        Gate::authorize('cajas.ver_todas');

        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'customer' => ['nullable', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', Rule::in(['pending', 'paid', 'all'])],
        ]);

        return view('cash-receipts.pending', [
            ...$pending->forManagement($filters),
            'branches' => Branch::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }
}
