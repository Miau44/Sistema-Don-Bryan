<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $codes = ['USD', 'PEN'];
            $receipts = DB::table('cash_receipts')->whereIn('currency_code', $codes)
                ->get(['id', 'internal_identifier_id', 'cash_movement_id']);
            $receiptIds = $receipts->pluck('id');
            $movementIds = $receipts->pluck('cash_movement_id')->filter();
            $identifierIds = $receipts->pluck('internal_identifier_id');

            DB::table('cash_receipts')->whereIn('id', $receiptIds)->delete();
            DB::table('internal_identifiers')->whereIn('id', $identifierIds)->delete();
            DB::table('cash_movements')->whereIn('currency_code', $codes)->orWhereIn('id', $movementIds)->delete();
            DB::table('cash_session_counts')->whereIn('currency_code', $codes)->delete();
            DB::table('cash_session_balances')->whereIn('currency_code', $codes)->delete();
            DB::table('cash_demo_opening_balances')->whereIn('currency_code', $codes)->delete();
            DB::table('cash_drawer_currencies')->whereIn('currency_code', $codes)->delete();

            foreach (DB::table('audit_logs')->whereNotNull('metadata')->get(['id', 'metadata']) as $log) {
                $metadata = json_decode($log->metadata, true);
                if (! is_array($metadata)) {
                    continue;
                }

                $containsRemovedCurrency = false;
                $clean = function (array $values) use (&$clean, &$containsRemovedCurrency, $codes): array {
                    foreach ($values as $key => $value) {
                        if (in_array((string) $key, $codes, true)) {
                            unset($values[$key]);
                            $containsRemovedCurrency = true;
                        } elseif (is_array($value)) {
                            $values[$key] = $clean($value);
                        } elseif (is_string($value) && in_array($value, $codes, true)) {
                            unset($values[$key]);
                            $containsRemovedCurrency = true;
                        }
                    }

                    return $values;
                };
                $metadata = $clean($metadata);

                if ($containsRemovedCurrency) {
                    DB::table('audit_logs')->where('id', $log->id)->update([
                        'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }

            DB::table('currencies')->whereIn('code', $codes)->delete();

            DB::table('audit_logs')->insert([
                'action' => 'divisas_retiradas',
                'entity_type' => 'system',
                'reason' => 'Retiro solicitado por el propietario; los saldos activos quedan limitados a bolivianos.',
                'metadata' => json_encode([
                    'recibos' => $receiptIds->count(),
                    'movimientos' => $movementIds->count(),
                    'monedas_restantes' => DB::table('currencies')->count(),
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('El retiro de datos de monedas no se puede revertir sin restaurar respaldos previos.');
    }
};
