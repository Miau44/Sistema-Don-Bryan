<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashTransferRequest;
use App\Models\User;
use App\Services\CashClosureService;
use App\Services\CashMovementService;
use App\Services\CashReceiptService;
use App\Services\CashSessionService;
use App\Services\CashTransferService;
use Illuminate\Database\Seeder;
use LogicException;

class OwnerDemonstrationSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new LogicException('Los datos ficticios de demostración están bloqueados en producción.');
        }

        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $sessions = [];
        $day = now()->format('Ymd');

        foreach (range(1, 6) as $number) {
            if ($number === 3) {
                continue;
            }

            $worker = User::query()->where('email', sprintf('trabajador%02d@demo.local', $number))->firstOrFail();
            $branch = Branch::query()->where('code', sprintf('SUC-%02d', $number))->firstOrFail();
            $drawer = CashDrawer::query()->where('branch_id', $branch->id)->where('code', 'CAJA-01')->firstOrFail();
            $sessions[$number] = app(CashSessionService::class)->open(
                $worker,
                (int) $drawer->id,
                $this->key("owner-demo-{$day}-open-{$number}"),
                '20000.00',
                'Saldo ficticio para demostración presencial.',
            );
        }

        $workerOne = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $receipts = app(CashReceiptService::class);
        $receipts->create($sessions[1], $workerOne, [
            'customer_name' => 'Cliente demostración 01',
            'origin' => 'El Alto',
            'weight_total' => '6.100000',
            'gold_purity' => '96.000000',
            'price_per_gram' => '1330.000000',
            'payment_option' => 'full',
            'idempotency_key' => $this->key("owner-demo-{$day}-receipt-1"),
        ]);
        $receipts->create($sessions[1], $workerOne, [
            'customer_name' => 'Cliente demostración 02',
            'origin' => 'La Paz',
            'weight_total' => '2.000000',
            'gold_purity' => '91.600000',
            'price_per_gram' => '1500.000000',
            'payment_option' => 'full',
            'idempotency_key' => $this->key("owner-demo-{$day}-receipt-2"),
        ]);

        $movements = app(CashMovementService::class);
        $movements->record($sessions[1], $workerOne, 'income', '500.00', 'BOB', 'Ingreso demostrativo', 'DEMO-ING-500', $this->key("owner-demo-{$day}-income"), observations: 'Aporte ficticio para la presentación.');
        $movements->record($sessions[1], $workerOne, 'expense', '100.00', 'BOB', 'Gasto demostrativo', 'DEMO-EGR-100', $this->key("owner-demo-{$day}-expense"), observations: 'Compra ficticia de materiales.');

        $branchOne = Branch::query()->where('code', 'SUC-01')->firstOrFail();
        $branchTwo = Branch::query()->where('code', 'SUC-02')->firstOrFail();
        $transfers = app(CashTransferService::class);
        $send = $transfers->declareFromTypedBranchName($sessions[1], $workerOne, 'send', $branchTwo->name, '200.00', 'DEMO-TR-200', $this->key("owner-demo-{$day}-send"), 'Traslado demostrativo', 'Declaración ficticia autorizada para la demostración.');
        $workerTwo = User::query()->where('email', 'trabajador02@demo.local')->firstOrFail();
        $receive = $transfers->declareFromTypedBranchName($sessions[2], $workerTwo, 'receive', $branchOne->name, '200.00', 'DEMO-TR-200', $this->key("owner-demo-{$day}-receive"), 'Traslado demostrativo', 'Declaración ficticia autorizada para la demostración.');
        $transfer = $send->fresh();
        if ($transfer->status === 'matched' && $receive->fresh()->status === 'matched') {
            $transfers->approve($transfer, $admin);
        }

        $denominations = ['10' => 0, '20' => 0, '50' => 0, '100' => 200, '200' => 0, '0_5' => 0, '1' => 0, '2' => 0, '5' => 0];
        app(CashClosureService::class)->close(
            $sessions[6],
            User::query()->where('email', 'trabajador06@demo.local')->firstOrFail(),
            [],
            'Cierre ficticio para demostrar el arqueo completo.',
            $this->key("owner-demo-{$day}-close-6"),
            null,
            $denominations,
            'Trabajador Demo 06',
            '11111106',
            'Recepcionista de demostración',
            '22222206',
        );

        if (CashTransferRequest::query()->whereIn('id', [$send->id, $receive->id])->where('status', 'confirmed')->count() !== 2) {
            throw new LogicException('No se pudo confirmar el traslado ficticio de demostración.');
        }
    }

    private function key(string $value): string
    {
        $hex = md5($value);

        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
    }
}
