<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Branch::class);
        $query = Branch::query()->orderBy('code');
        if (! auth()->user()->hasPermission('sucursales.ver_todas')) {
            $query->whereIn('id', auth()->user()->assignedBranches()->select('branches.id'));
            $query->withCount(['cashDrawers' => fn ($drawers) => $drawers->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'))]);
        } else {
            $query->withCount('cashDrawers');
        }

        return view('branches.index', ['branches' => $query->get()]);
    }

    public function create(): View
    {
        Gate::authorize('manage', Branch::class);

        return view('branches.form', ['branch' => new Branch]);
    }

    public function show(Branch $branch): View
    {
        Gate::authorize('view', $branch);
        $drawers = $branch->cashDrawers();
        if (! auth()->user()->hasPermission('sucursales.ver_todas')) {
            $drawers->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'));
        }
        $branch->setRelation('cashDrawers', $drawers->with('currencies')->with(['assignments' => fn ($query) => $query->whereNull('ends_at')->with('user')])->get());

        return view('branches.show', compact('branch'));
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);
        $branch = Branch::query()->create($data);
        $audit->record('sucursal_creada', $branch, metadata: ['code' => $branch->code]);

        return redirect()->route('branches.index')->with('status', 'Sucursal creada.');
    }

    public function edit(Branch $branch): View
    {
        Gate::authorize('manage', Branch::class);

        return view('branches.form', compact('branch'));
    }

    public function update(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', 'unique:branches,code,'.$branch->id],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);
        $branch->update($data);
        $audit->record('sucursal_actualizada', $branch);

        return redirect()->route('branches.index')->with('status', 'Sucursal actualizada.');
    }

    public function toggle(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $branch->update(['is_active' => ! $branch->is_active]);
        $audit->record($branch->is_active ? 'sucursal_activada' : 'sucursal_desactivada', $branch, reason: $data['reason']);

        return back()->with('status', 'Estado de la sucursal actualizado.');
    }
}
