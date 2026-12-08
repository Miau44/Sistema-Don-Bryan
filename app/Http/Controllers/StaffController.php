<?php

namespace App\Http\Controllers;

use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\CashSession;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        Gate::authorize('usuarios.administrar');

        return view('staff.index', ['users' => User::query()->with(['drawerAssignments' => fn ($query) => $query->whereNull('ends_at')->with('cashDrawer.branch')])->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('usuarios.administrar');

        return view('staff.form', ['user' => new User, ...$this->formOptions()]);
    }

    public function photo(User $user)
    {
        abort_unless($user->is(auth()->user()) || auth()->user()->hasPermission('usuarios.administrar'), 403);
        $photo = DB::table('user_profile_photos')->where('user_id', $user->id)->first();
        abort_if(! $photo || ! $user->has_profile_photo, 404);
        $content = base64_decode($photo->content_base64, true);
        abort_if($content === false, 404);

        return response($content, 200, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('usuarios.administrar');
        $data = $this->validated($request);
        abort_if($data['role'] === 'administrador' && ! auth()->user()->isAdmin(), 403);
        $user = DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'given_names' => $data['given_names'] ?? null,
                'paternal_surname' => $data['paternal_surname'] ?? null,
                'maternal_surname' => $data['maternal_surname'] ?? null,
                'email' => strtolower($data['email']),
                'role' => $data['role'],
                'password' => $data['password'],
                'is_active' => true,
            ]);
            $this->assignDrawer($user, $data['cash_drawer_id'] ?? null);

            return $user;
        });
        $this->storePhoto($request, $user);
        $audit->record('usuario_creado', $user, metadata: ['role' => $user->role]);

        return redirect()->route('staff.index')->with('status', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        Gate::authorize('usuarios.administrar');
        abort_if($user->role === 'administrador' && ! auth()->user()->isAdmin(), 403);
        $activeAssignment = $user->drawerAssignments()->whereNull('ends_at')->latest('starts_at')->first();

        return view('staff.form', ['user' => $user, ...$this->formOptions(), 'selectedDrawer' => $activeAssignment?->cash_drawer_id]);
    }

    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('usuarios.administrar');
        abort_if($user->role === 'administrador' && ! auth()->user()->isAdmin(), 403);
        $data = $this->validated($request, $user);
        abort_if($data['role'] === 'administrador' && ! auth()->user()->isAdmin(), 403);
        DB::transaction(function () use ($data, $user): void {
            $user->update([
                'name' => $data['name'],
                'given_names' => $data['given_names'] ?? null,
                'paternal_surname' => $data['paternal_surname'] ?? null,
                'maternal_surname' => $data['maternal_surname'] ?? null,
                'email' => strtolower($data['email']),
                'role' => $data['role'],
                'password' => $data['password'] ?? $user->password,
            ]);
            $this->assignDrawer($user, $data['cash_drawer_id'] ?? null);
        });
        $this->storePhoto($request, $user);
        $audit->record('usuario_actualizado', $user, metadata: ['role' => $user->role]);

        return redirect()->route('staff.index')->with('status', 'Usuario actualizado.');
    }

    public function toggle(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('usuarios.administrar');
        abort_if($user->role === 'administrador' && ! auth()->user()->isAdmin(), 403);
        abort_if($user->is(auth()->user()), 422, 'No puedes desactivar tu propia cuenta.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        DB::transaction(function () use ($user): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($lockedUser->is_active && CashSession::query()->where('user_id', $lockedUser->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['user' => 'Cierra la jornada abierta antes de desactivar esta cuenta.']);
            }
            $lockedUser->update(['is_active' => ! $lockedUser->is_active]);
            if (! $lockedUser->is_active) {
                $lockedUser->drawerAssignments()->whereNull('ends_at')->update(['ends_at' => now()]);
            }
        });
        $user->refresh();
        $audit->record($user->is_active ? 'usuario_activado' : 'usuario_desactivado', $user, reason: $data['reason']);

        return back()->with('status', 'Estado de la cuenta actualizado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'given_names' => ['nullable', 'string', 'max:150'],
            'paternal_surname' => ['nullable', 'string', 'max:100'],
            'maternal_surname' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::exists('roles', 'code')->where('is_active', true)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:10', 'confirmed'],
            'cash_drawer_id' => ['nullable', 'integer', 'exists:cash_drawers,id'],
        ]);

        $role = Role::query()->where('code', $data['role'])->firstOrFail();

        if ($role->requires_cash_assignment && empty($data['cash_drawer_id'])) {
            throw ValidationException::withMessages(['cash_drawer_id' => 'Asigna una caja activa a cada cuenta de trabajador.']);
        }

        if (! $role->requires_cash_assignment && ! empty($data['cash_drawer_id'])) {
            throw ValidationException::withMessages(['cash_drawer_id' => 'Este cargo no requiere una asignación de caja.']);
        }

        return $data;
    }

    private function storePhoto(Request $request, User $user): void
    {
        if (! $request->hasFile('photo')) {
            return;
        }

        $file = $request->file('photo');
        DB::table('user_profile_photos')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'content_base64' => base64_encode($file->get()),
                'mime_type' => $file->getMimeType(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
        $user->update(['has_profile_photo' => true]);
    }

    private function assignDrawer(User $user, ?int $drawerId): void
    {
        if ($drawerId === null) {
            $user->drawerAssignments()->whereNull('ends_at')->update(['ends_at' => now()]);

            return;
        }

        $drawer = CashDrawer::query()->whereKey($drawerId)->lockForUpdate()->firstOrFail();
        abort_unless($drawer->is_active && $drawer->branch->is_active, 422, 'La caja o sucursal seleccionada está inactiva.');
        $current = $user->drawerAssignments()->whereNull('ends_at')->latest('starts_at')->first();
        if ($current?->cash_drawer_id === $drawer->id) {
            return;
        }
        if (CashSession::query()->where('user_id', $user->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['cash_drawer_id' => 'Cierra la jornada abierta antes de cambiar esta asignación.']);
        }
        $user->drawerAssignments()->whereNull('ends_at')->update(['ends_at' => now()]);
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $drawer->id,
            'user_id' => $user->id,
            'starts_at' => now(),
            'assigned_by' => auth()->id(),
        ]);
    }

    /** @return array{branches: Collection, drawers: Collection} */
    private function formOptions(): array
    {
        return [
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(),
            'drawers' => CashDrawer::query()->where('is_active', true)->with('branch')->orderBy('branch_id')->get(),
        ];
    }
}
