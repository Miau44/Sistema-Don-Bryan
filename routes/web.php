<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CashDrawerController;
use App\Http\Controllers\CashDailyReportController;
use App\Http\Controllers\CashOverviewController;
use App\Http\Controllers\CashReceiptController;
use App\Http\Controllers\CashReceiptPendingController;
use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\CashTransferController;
use App\Http\Controllers\ThermalReceiptTestController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OperationTypeController;
use App\Http\Controllers\OperationalDataResetController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StaffController;
use App\Models\Branch;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/ingresar');
Route::get('/ingresar', [AuthController::class, 'create'])->name('login');
Route::post('/ingresar', [AuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
Route::post('/salir', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', EnsureActiveUser::class])->group(function (): void {
    Route::get('/panel', DashboardController::class)->name('dashboard');
    Route::post('/panel/reiniciar-datos-operativos', OperationalDataResetController::class)
        ->middleware(['can:operaciones.reiniciar_datos', 'throttle:3,60'])
        ->name('dashboard.operational-data.reset');
    Route::get('/perfil', function () {
        $user = auth()->user();
        $branches = $user->hasPermission('sucursales.ver_todas')
            ? Branch::query()->where('is_active', true)->orderBy('code')->get()
            : $user->assignedBranches()->where('is_active', true)->orderBy('code')->get();

        return view('profile', compact('branches'));
    })->name('profile');
    Route::get('/clientes/buscar', [ClientController::class, 'search'])->name('clients.search');
    Route::resource('/clientes', ClientController::class)->except(['destroy'])->names('clients')->parameters(['clientes' => 'client']);
    Route::patch('/clientes/{client}/estado', [ClientController::class, 'toggle'])->whereNumber('client')->name('clients.toggle');
    Route::get('/usuarios/{user}/foto', [StaffController::class, 'photo'])->whereNumber('user')->name('staff.photo');

    Route::get('/sucursales', [BranchController::class, 'index'])->name('branches.index');
    Route::get('/sucursales/{branch}', [BranchController::class, 'show'])->whereNumber('branch')->name('branches.show');

    Route::middleware('can:sucursales.administrar')->group(function (): void {
        Route::get('/sucursales/crear', [BranchController::class, 'create'])->name('branches.create');
        Route::post('/sucursales', [BranchController::class, 'store'])->name('branches.store');
        Route::get('/sucursales/{branch}/editar', [BranchController::class, 'edit'])->name('branches.edit');
        Route::put('/sucursales/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::patch('/sucursales/{branch}/estado', [BranchController::class, 'toggle'])->name('branches.toggle');
    });

    Route::get('/cajas', [CashDrawerController::class, 'index'])->name('cash-drawers.index');
    Route::get('/cajas/{cashDrawer}', [CashDrawerController::class, 'show'])->whereNumber('cashDrawer')->name('cash-drawers.show');
    Route::get('/jornadas', [CashSessionController::class, 'index'])->name('cash-sessions.index');
    Route::get('/jornadas/prueba-impresion-recibo', [ThermalReceiptTestController::class, 'index'])->name('cash-receipts.test-print');
    Route::post('/jornadas', [CashSessionController::class, 'open'])->name('cash-sessions.open');
    Route::get('/jornadas/{cashSession}', [CashSessionController::class, 'show'])->whereNumber('cashSession')->name('cash-sessions.show');
    Route::get('/jornadas/{cashSession}/movimientos/{cashMovement}', [CashSessionController::class, 'showMovement'])->whereNumber('cashSession')->whereNumber('cashMovement')->name('cash-sessions.movements.show');
    Route::get('/jornadas/{cashSession}/estado', [CashSessionController::class, 'status'])->whereNumber('cashSession')->name('cash-sessions.status');
    Route::post('/jornadas/{cashSession}/movimientos', [CashSessionController::class, 'storeMovement'])->name('cash-sessions.movements.store');
    Route::post('/jornadas/{cashSession}/traslados', [CashSessionController::class, 'storeTransferDeclaration'])->name('cash-sessions.transfers.store');
    Route::post('/jornadas/{cashSession}/cierre', [CashSessionController::class, 'close'])->name('cash-sessions.close');
    Route::post('/jornadas/{cashSession}/rectificar-conteo', [CashSessionController::class, 'rectifyCount'])->middleware('can:cajas.administrar')->name('cash-sessions.counts.rectify');
    Route::get('/jornadas/{cashSession}/fotografia', [CashSessionController::class, 'photo'])->name('cash-sessions.photo');
    Route::get('/jornadas/{cashSession}/pdf', [CashSessionController::class, 'pdf'])->name('cash-sessions.pdf');
    Route::get('/jornadas/{cashSession}/excel', [CashSessionController::class, 'excel'])->name('cash-sessions.excel');
    Route::get('/jornadas/{cashSession}/recibos/nuevo', [CashReceiptController::class, 'create'])->name('cash-receipts.create');
    Route::post('/jornadas/{cashSession}/recibos', [CashReceiptController::class, 'store'])->name('cash-receipts.store');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}', [CashReceiptController::class, 'show'])->whereNumber('cashReceipt')->name('cash-receipts.show');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}/editar', [CashReceiptController::class, 'edit'])->whereNumber('cashReceipt')->name('cash-receipts.edit');
    Route::put('/jornadas/{cashSession}/recibos/{cashReceipt}', [CashReceiptController::class, 'update'])->whereNumber('cashReceipt')->name('cash-receipts.update');
    Route::post('/jornadas/{cashSession}/recibos/{cashReceipt}/abonos', [CashReceiptController::class, 'storeInstallment'])->whereNumber('cashReceipt')->name('cash-receipts.installments.store');
    Route::post('/gerencia/recibos/{cashReceipt}/pago-directo', [CashReceiptController::class, 'storeManagementDirectPayment'])->whereNumber('cashReceipt')->middleware('can:recibos.pago_directo')->name('cash-receipts.management-payment.store');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}/pdf', [CashReceiptController::class, 'pdf'])->whereNumber('cashReceipt')->name('cash-receipts.pdf');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}/imprimir', [CashReceiptController::class, 'print'])->whereNumber('cashReceipt')->name('cash-receipts.print');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}/imprimir/certificado', [CashReceiptController::class, 'printCertificate'])->whereNumber('cashReceipt')->name('cash-receipts.print.certificate');
    Route::post('/jornadas/{cashSession}/recibos/{cashReceipt}/imprimir/firmar', [CashReceiptController::class, 'printSignature'])->whereNumber('cashReceipt')->middleware('throttle:30,1')->name('cash-receipts.print.signature');
    Route::get('/jornadas/{cashSession}/recibos/{cashReceipt}/pagos/{cashReceiptPayment}/imprimir', [CashReceiptController::class, 'printPayment'])->whereNumber('cashReceipt')->whereNumber('cashReceiptPayment')->name('cash-receipts.payments.print');
    Route::get('/gerencia/saldos', CashOverviewController::class)->name('cash-overview.index');
    Route::get('/gerencia/reporte-diario', CashDailyReportController::class)->name('cash-sessions.global-report')->middleware('can:cajas.ver_todas');
    Route::get('/gerencia/reporte-diario/pdf', [CashDailyReportController::class, 'pdf'])->name('cash-sessions.global-report.pdf')->middleware('can:cajas.ver_todas');
    Route::get('/gerencia/reporte-diario/planilla.pdf', [CashDailyReportController::class, 'managerSheetPdf'])->name('cash-sessions.global-report.manager-sheet')->middleware('can:cajas.ver_todas');
    Route::get('/gerencia/pendientes', CashReceiptPendingController::class)->name('cash-receipts.pending')->middleware('can:cajas.ver_todas');
    Route::get('/gerencia/traslados', [CashTransferController::class, 'index'])->name('cash-transfers.index')->middleware('can:traslados.administrar');
    Route::post('/gerencia/traslados/{cashTransferRequest}/identificar', [CashTransferController::class, 'identify'])->name('cash-transfers.identify')->middleware('can:traslados.administrar');
    Route::post('/gerencia/traslados/{cashTransferRequest}/confirmar', [CashTransferController::class, 'approve'])->name('cash-transfers.approve')->middleware('can:traslados.administrar');
    Route::post('/gerencia/traslados/{cashTransferRequest}/rechazar', [CashTransferController::class, 'reject'])->name('cash-transfers.reject')->middleware('can:traslados.administrar');
    Route::middleware('can:cajas.administrar')->group(function (): void {
        Route::get('/cajas/crear', [CashDrawerController::class, 'create'])->name('cash-drawers.create');
        Route::post('/cajas', [CashDrawerController::class, 'store'])->name('cash-drawers.store');
        Route::get('/cajas/{cashDrawer}/editar', [CashDrawerController::class, 'edit'])->name('cash-drawers.edit');
        Route::put('/cajas/{cashDrawer}', [CashDrawerController::class, 'update'])->name('cash-drawers.update');
        Route::patch('/cajas/{cashDrawer}/estado', [CashDrawerController::class, 'toggle'])->name('cash-drawers.toggle');
    });

    Route::middleware('can:usuarios.administrar')->group(function (): void {
        Route::resource('/usuarios', StaffController::class)->except(['show', 'destroy'])->names('staff')->parameters(['usuarios' => 'user']);
        Route::patch('/usuarios/{user}/estado', [StaffController::class, 'toggle'])->name('staff.toggle');
    });
    Route::get('/auditoria', [AuditLogController::class, 'index'])->middleware('can:auditoria.ver')->name('audit.index');
    Route::middleware('can:operaciones.administrar')->group(function (): void {
        Route::get('/tipos-operacion', [OperationTypeController::class, 'index'])->name('operation-types.index');
        Route::post('/tipos-operacion', [OperationTypeController::class, 'store'])->name('operation-types.store');
        Route::patch('/tipos-operacion/{operationType}/estado', [OperationTypeController::class, 'toggle'])->name('operation-types.toggle');
        Route::post('/tipos-operacion/{operationType}/reservar-codigo', [OperationTypeController::class, 'nextCode'])->name('operation-types.next-code');
    });
    Route::middleware('can:roles.administrar')->group(function (): void {
        Route::get('/cargos', [RoleController::class, 'index'])->name('roles.index');
        Route::post('/cargos', [RoleController::class, 'store'])->name('roles.store');
        Route::patch('/cargos/{role}/estado', [RoleController::class, 'toggle'])->name('roles.toggle');
    });
});
