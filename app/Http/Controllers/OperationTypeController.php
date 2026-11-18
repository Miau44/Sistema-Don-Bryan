<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OperationType;
use App\Services\AuditLogger;
use App\Services\InternalCodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OperationTypeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('operaciones.administrar');

        return view('operation-types.index', [
            'types' => OperationType::query()->orderBy('code')->get(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('operaciones.administrar');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z][A-Z0-9_]*$/', 'unique:operation_types,code'],
            'name' => ['required', 'string', 'max:100'],
            'scope' => ['required', Rule::in(['global', 'branch'])],
        ]);
        $type = OperationType::query()->create($data);
        $audit->record('tipo_operacion_creado', $type);

        return back()->with('status', 'Tipo de operación creado.');
    }

    public function toggle(OperationType $operationType, Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('operaciones.administrar');
        abort_if($operationType->is_system, 422, 'Los tipos base no se pueden desactivar.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $operationType->update(['is_active' => ! $operationType->is_active]);
        $audit->record($operationType->is_active ? 'tipo_operacion_activado' : 'tipo_operacion_desactivado', $operationType, reason: $data['reason']);

        return back()->with('status', 'Estado del tipo actualizado.');
    }

    public function nextCode(OperationType $operationType, Request $request, InternalCodeGenerator $generator, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('operaciones.administrar');
        $data = $request->validate(['branch_id' => ['nullable', 'integer', 'exists:branches,id']]);
        $branch = isset($data['branch_id']) ? Branch::query()->findOrFail($data['branch_id']) : null;
        $identifier = $generator->next($operationType, $branch);
        $audit->record('codigo_interno_reservado', $identifier, metadata: ['code' => $identifier->code]);

        return back()->with('status', 'Código interno reservado: '.$identifier->code);
    }
}
