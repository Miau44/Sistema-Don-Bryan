<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CodeSequence;
use App\Models\InternalIdentifier;
use App\Models\OperationType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InternalCodeGenerator
{
    public function next(OperationType $type, ?Branch $branch = null, ?int $year = null, ?User $createdBy = null): InternalIdentifier
    {
        if (! $type->is_active) {
            throw new InvalidArgumentException('El tipo de operación está inactivo.');
        }

        if ($type->scope === 'branch' && $branch === null) {
            throw new InvalidArgumentException('Este tipo de código requiere una sucursal.');
        }

        if ($type->scope === 'global' && $branch !== null) {
            throw new InvalidArgumentException('Este tipo de código usa una serie global.');
        }

        $scopeKey = $type->scope === 'branch' ? $branch->code : 'GLOBAL';
        $scopeToken = $type->scope === 'branch'
            ? preg_replace('/[^A-Z0-9]/', '', strtoupper($scopeKey)).'-B'.$branch->getKey()
            : 'G';
        $year ??= (int) now()->year;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($type, $scopeKey, $scopeToken, $year, $createdBy): InternalIdentifier {
                    $sequence = CodeSequence::query()
                        ->where('operation_type_id', $type->id)
                        ->where('scope_key', $scopeKey)
                        ->where('year', $year)
                        ->lockForUpdate()
                        ->first();

                    if (! $sequence) {
                        $sequence = CodeSequence::query()->create([
                            'operation_type_id' => $type->id,
                            'scope_key' => $scopeKey,
                            'year' => $year,
                            'current_number' => 0,
                        ]);

                        $sequence = CodeSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
                    }

                    $sequence->current_number++;
                    $sequence->save();

                    $code = $type->code === 'RECIBO'
                        ? sprintf('recibo-%02d-%02d-%03d', (int) now()->month, $year % 100, $sequence->current_number)
                        : sprintf('INT-%s-%s-%04d-%06d', strtoupper($type->code), $scopeToken, $year, $sequence->current_number);

                    return InternalIdentifier::query()->create([
                        'operation_type_id' => $type->id,
                        'scope_key' => $scopeKey,
                        'year' => $year,
                        'sequence_number' => $sequence->current_number,
                        'code' => $code,
                        'created_by' => $createdBy?->id ?? auth()->id(),
                    ]);
                }, 5);
            } catch (QueryException $exception) {
                $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
                if (! in_array($sqlState, ['23000', '23505', '40001'], true) && ! str_contains(strtolower($exception->getMessage()), 'locked')) {
                    throw $exception;
                }

                if ($attempt === 2) {
                    throw $exception;
                }
            }
        }

        throw new InvalidArgumentException('No fue posible reservar un código interno.');
    }
}
