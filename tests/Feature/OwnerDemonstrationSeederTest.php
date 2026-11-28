<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\CashTransferRequest;
use App\Models\User;
use App\Services\CashReportService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OwnerDemonstrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerDemonstrationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fictional_demonstration_data_is_idempotent_and_covers_the_daily_flow(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(OwnerDemonstrationSeeder::class);
        $this->seed(OwnerDemonstrationSeeder::class);

        $this->assertSame(4, CashSession::query()->count());
        $this->assertSame(2, CashReceipt::query()->count());
        $this->assertSame(2, CashTransferRequest::query()->where('status', 'confirmed')->count());
        $this->assertSame(1, CashSession::query()->where('status', 'closed')->count());
        $workerThree = User::query()->where('email', 'trabajador03@demo.local')->firstOrFail();
        $this->assertSame(0, CashSession::query()->where('user_id', $workerThree->id)->count());

        $workerOne = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $sessionOne = CashSession::query()->where('user_id', $workerOne->id)->firstOrFail();
        $report = app(CashReportService::class)->forSession($sessionOne);
        $this->assertSame('8.100000', $report['receipt_totals']['weight']);
        $this->assertSame('11113.00', $report['receipt_totals']['paid']);
        $this->assertSame(6, count($report['movement_history']));
        $this->assertSame('APERTURA', $report['movement_history'][0]['code']);
        $this->assertSame('20000.00', $report['movement_history'][0]['balance']);
        $this->assertSame('9087.00', $report['balances']['BOB']['theoretical']);

        $closed = CashSession::query()->where('status', 'closed')->firstOrFail();
        $count = $closed->counts()->where('currency_code', 'BOB')->firstOrFail();
        $this->assertSame('20000.00', $count->counted_amount);
        $this->assertSame(200, $count->denomination_counts['100']);
    }

    public function test_confirmed_demo_staff_keep_distinct_offices_and_cash_drawers(): void
    {
        $this->seed(DatabaseSeeder::class);

        $confirmedStaff = [
            'trabajador01@demo.local' => ['Gabriela', 'Oficina Garita 2'],
            'trabajador02@demo.local' => ['Sonia', 'Oficina Garita 1'],
            'trabajador03@demo.local' => ['Yuli', 'Oficina Garita 3'],
            'trabajador04@demo.local' => ['Dana', 'Oficina Cementerio'],
            'trabajador05@demo.local' => ['Jesús', 'Oficina Kollasuyo'],
            'trabajador06@demo.local' => ['Viki', 'Oficina Ceja 1'],
        ];

        foreach ($confirmedStaff as $email => [$name, $office]) {
            $worker = User::query()->where('email', $email)->firstOrFail();
            $drawer = $worker->assignedCashDrawers()->with('branch')->firstOrFail();
            $this->assertSame($name, $worker->name);
            $this->assertSame($office, $drawer->branch->name);
            $this->assertSame(1, $worker->assignedCashDrawers()->count());
        }

        $gabrielaDrawer = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail()->assignedCashDrawers()->firstOrFail();
        $yuliDrawer = User::query()->where('email', 'trabajador03@demo.local')->firstOrFail()->assignedCashDrawers()->firstOrFail();
        $this->assertNotSame($gabrielaDrawer->branch_id, $yuliDrawer->branch_id);
        $this->assertNotSame($gabrielaDrawer->id, $yuliDrawer->id);
        $this->assertSame(6, Branch::query()->count());
        $this->assertDatabaseHas('users', ['email' => 'trabajador06@demo.local', 'name' => 'Viki', 'is_active' => true]);
    }
}
