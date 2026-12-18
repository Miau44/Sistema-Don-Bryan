<?php

namespace App\Services;

use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class OperationalDataResetService
{
    /**
     * Remove operating-period records while preserving client profiles and system configuration.
     * The caller must have confirmed that required reports were archived outside this application.
     *
     * @return array{deleted: array<string, int>, photos_deleted: bool}
     */
    public function reset(User $admin): array
    {
        $deleted = DB::transaction(function () use ($admin): array {
            // Opening a session locks its drawer. Lock the same rows first so a new workday cannot
            // start while the reset is checking and deleting the current operational records.
            CashDrawer::query()->orderBy('id')->lockForUpdate()->get(['id']);
            CashSession::query()->orderBy('id')->lockForUpdate()->get(['id']);

            if (CashSession::query()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages([
                    'operational_reset' => 'Primero cierra todas las jornadas abiertas. No se borró ningún dato.',
                ]);
            }

            if (DB::table('cash_transfer_requests')->whereIn('status', ['pending', 'pending_identification', 'matched'])->exists()) {
                throw ValidationException::withMessages([
                    'operational_reset' => 'Resuelve los traslados pendientes antes del reinicio. No se borró ningún dato.',
                ]);
            }

            if (DB::table('cash_management_funding_requests')->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'operational_reset' => 'Resuelve las solicitudes de fondos pendientes antes del reinicio. No se borró ningún dato.',
                ]);
            }

            $tables = [
                'cash_receipt_edits',
                'cash_receipt_items',
                'cash_receipt_payments',
                'cash_receipts',
                'cash_transfer_requests',
                'cash_management_funding_requests',
                'cash_session_count_rectifications',
                'cash_session_counts',
                'cash_session_balances',
                'cash_movements',
                'cash_sessions',
                'internal_identifiers',
                'audit_logs',
            ];

            $counts = [];
            foreach ($tables as $table) {
                $counts[$table] = DB::table($table)->count();
            }

            // Transfer pairs reference one another with RESTRICT, so clear the links before deletion.
            DB::table('cash_transfer_requests')->whereNotNull('paired_request_id')->update(['paired_request_id' => null]);

            foreach ($tables as $table) {
                DB::table($table)->delete();
            }

            // Start receipt and internal-operation numbering over without deleting operation types.
            DB::table('code_sequences')->update([
                'current_number' => 0,
                'updated_at' => now(),
            ]);

            // Keep one minimal trace that the reset occurred; all previous operational audit data is removed.
            app(AuditLogger::class)->record(
                'reinicio_operativo_mensual',
                'Sistema',
                null,
                'Reinicio solicitado desde el panel gerencial después de confirmar el archivo de reportes.',
                ['deleted_record_counts' => $counts],
            );

            return $counts;
        }, 5);

        // Closure-count photos contain operational information too. They live only under this dedicated path.
        $photoFiles = [];
        try {
            $disk = Storage::disk('local');
            $photoFiles = $disk->allFiles('cash-counts');
            $photosDeleted = $photoFiles === [] || $disk->delete($photoFiles);
        } catch (Throwable) {
            $photosDeleted = false;
        }

        if (! $photosDeleted) {
            Log::critical('El reinicio operativo terminó, pero no se pudieron borrar todos los archivos de conteo de caja.', [
                'files_found' => count($photoFiles),
                'admin_id' => $admin->id,
            ]);
        }

        return ['deleted' => $deleted, 'photos_deleted' => $photosDeleted];
    }
}
