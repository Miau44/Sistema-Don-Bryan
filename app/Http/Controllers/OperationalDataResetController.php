<?php

namespace App\Http\Controllers;

use App\Services\OperationalDataResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationalDataResetController extends Controller
{
    public function __invoke(Request $request, OperationalDataResetService $reset): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirmation' => ['required', 'string', Rule::in(['BORRAR DATOS OPERATIVOS'])],
            'archive_confirmed' => ['accepted'],
        ], [
            'password.required' => 'Ingresa tu contraseña para confirmar el reinicio.',
            'password.current_password' => 'La contraseña no coincide con la cuenta administradora.',
            'confirmation.in' => 'Escribe exactamente BORRAR DATOS OPERATIVOS.',
            'archive_confirmed.accepted' => 'Confirma que guardaste fuera del sistema los reportes que necesitas conservar.',
        ]);

        $result = $reset->reset($request->user());
        $message = $result['photos_deleted']
            ? 'Se reiniciaron los datos operativos. Se conservaron los perfiles de clientes y la configuración del sistema.'
            : 'Los registros operativos se reiniciaron, pero algunos archivos de conteo no pudieron borrarse. Contacta al soporte antes de continuar.';

        return redirect()->route('dashboard')->with('status', $message);
    }
}
