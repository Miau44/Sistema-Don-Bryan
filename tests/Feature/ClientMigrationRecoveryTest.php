<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Services\CashReceiptService;
use App\Services\CashSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClientMigrationRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_08_000002_create_clients_and_link_receipts';

    public function test_unrecorded_completed_schema_can_resume_without_changing_clients_or_financial_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $client = $this->createClient();
        $session = app(CashSessionService::class)->open($worker, $worker->assignedCashDrawers()->firstOrFail()->id, (string) Str::uuid(), '10000.00');
        app(CashReceiptService::class)->create($session, $worker, [
            'client_id' => $client->id, 'customer_name' => $client->fullName(), 'origin' => 'La Paz',
            'ounce_usd' => '3782.04', 'exchange_rate' => '6.96', 'discount_percent' => '0',
            'items' => [['material' => 'pepa', 'weight_grams' => '1', 'gold_purity' => '97']],
            'payment_option' => 'partial', 'initial_payment_amount' => '100.50',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $tables = ['clients', 'cash_receipts', 'cash_receipt_items', 'cash_movements', 'cash_receipt_payments'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        DB::table('roles')->where('code', 'trabajador')->update(['permissions' => json_encode(['cajas.ver_asignada'])]);

        $this->resumeMigration();
        // Retry again to ensure permissions and schema objects are not duplicated.
        (require database_path('migrations/'.self::MIGRATION.'.php'))->up();

        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertSame(['cajas.ver_asignada', 'clientes.ver'], json_decode(DB::table('roles')->where('code', 'trabajador')->value('permissions'), true));
        $this->assertFalse(Schema::hasColumn('roles', 'id'));
    }

    public function test_migration_resumes_when_only_clients_table_was_created(): void
    {
        $client = $this->createClient();
        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->dropForeign(['client_id']);
            $table->dropIndex('cash_receipts_client_created_index');
            $table->dropColumn('client_id');
        });
        Schema::table('cash_receipt_items', fn (Blueprint $table) => $table->dropColumn('material'));

        $this->resumeMigration();

        $this->assertSame('1234567 LP', $client->fresh()->ci);
        $this->assertTrue(Schema::hasColumn('cash_receipts', 'client_id'));
        $this->assertTrue(Schema::hasColumn('cash_receipt_items', 'material'));
        $this->assertTrue(Schema::hasIndex('cash_receipts', 'cash_receipts_client_created_index'));
        $this->assertCount(1, array_filter(Schema::getForeignKeys('cash_receipts'), fn (array $key) => $key['columns'] === ['client_id']));
    }

    public function test_migration_restores_missing_foreign_key_and_index_on_an_existing_column(): void
    {
        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->dropForeign(['client_id']);
            $table->dropIndex('cash_receipts_client_created_index');
        });

        $this->resumeMigration();

        $this->assertTrue(Schema::hasIndex('cash_receipts', 'cash_receipts_client_created_index'));
        $this->assertCount(1, array_filter(Schema::getForeignKeys('cash_receipts'), fn (array $key) => $key['columns'] === ['client_id'] && $key['foreign_table'] === 'clients'));
    }

    private function resumeMigration(): void
    {
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->artisan('migrate', ['--force' => true, '--path' => 'database/migrations/'.self::MIGRATION.'.php'])->assertExitCode(0);
        $this->assertSame(1, DB::table('migrations')->where('migration', self::MIGRATION)->count());
    }

    private function createClient(): Client
    {
        return Client::query()->create([
            'given_names' => 'Maria', 'paternal_surname' => 'Quispe', 'maternal_surname' => 'Choque',
            'ci' => '1234567 LP', 'phone' => '70000000', 'department' => 'La Paz',
            'municipality' => 'La Paz', 'activity' => 'productor_minero', 'is_active' => true,
        ]);
    }
}
