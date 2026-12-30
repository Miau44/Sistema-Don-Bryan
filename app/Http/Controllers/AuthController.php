<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (! Auth::check()) {
            return view('auth.login');
        }

        return Auth::user()->role === 'trabajador'
            ? redirect()->route('cash-sessions.index')
            : redirect()->route('dashboard');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Las credenciales no son válidas o la cuenta está inactiva.'])->onlyInput('email');
        }

        if (! Auth::user()->roleDefinition?->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'El cargo de esta cuenta está inactivo.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $audit->record('inicio_sesion', 'App\\Models\\User', (string) Auth::id());

        if (Auth::user()->role === 'trabajador') {
            return redirect()->route('cash-sessions.index');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $audit->record('cierre_sesion', 'App\\Models\\User', (string) Auth::id());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
