<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(): View
    {
        Gate::authorize('auditoria.ver');

        return view('audit.index', ['entries' => AuditLog::query()->with('user')->latest('created_at')->paginate(30)]);
    }
}
