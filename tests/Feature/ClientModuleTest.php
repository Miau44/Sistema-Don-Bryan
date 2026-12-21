<?php

namespace Tests\Feature;

use App\Models\CashReceipt;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\User;
use App\Services\CashReceiptService;
use App\Services\CashSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClientModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_clients_can_be_created_searched_and_cannot_duplicate_ci(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $clientData = $this->clientData(['ci' => '1234567 lp']);

        $this->actingAs($admin)->post(route('clients.store'), $clientData)
            ->assertRedirect();
        $client = Client::query()->firstOrFail();
        $this->assertSame('1234567 LP', $client->ci);
        $this->get(route('clients.index', ['q' => 'María 1234567']))->assertOk()->assertSee('María Elena')->assertSee('1234567 LP');
        $this->getJson(route('clients.search', ['q' => '70012345']))->assertOk()->assertJsonPath('results.0.id', $client->id);
        $this->actingAs($admin)->post(route('clients.store'), $this->clientData(['ci' => '1234567 LP']))
            ->assertSessionHasErrors('ci');
        $this->assertSame(1, Client::query()->count());
    }

    public function test_worker_can_create_a_client_from_purchase_and_duplicate_ci_returns_existing_client(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '20000.00');
        $data = [...$this->clientData(['ci' => '7654321 LP']), 'cash_session_id' => $session->id];

        $created = $this->actingAs($worker)->postJson(route('clients.store'), $data)
            ->assertCreated()->assertJsonPath('client.full_name', 'María Elena Quispe Choque');
        $clientId = $created->json('client.id');

        $this->postJson(route('clients.store'), $data)->assertUnprocessable()
            ->assertJsonPath('existing_client.id', $clientId);
        $this->assertSame(1, Client::query()->count());
    }

    public function test_purchase_relation_profiles_history_and_calculates_weighted_commercial_stats(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '20000.00');
        $client = Client::query()->create($this->clientData(['ci' => '9876543 LP']));
        $receiptService = app(CashReceiptService::class);
        $first = $receiptService->create($session, $worker, $this->purchaseData($client, 'pepa', '1.000000', '80.000000', '1000'));
        $second = $receiptService->create($session, $worker, $this->purchaseData($client, 'asogue', '3.000000', '100.000000', '2000'));

        $this->assertSame($client->id, $first->fresh()->client_id);
        $this->assertSame($client->id, $second->fresh()->client_id);
        $this->assertSame('María Elena Quispe Choque', $first->fresh()->customer_name);
        $this->assertSame(2, $client->receipts()->count());
        $this->actingAs($worker)->get(route('clients.show', $client))->assertOk()
            ->assertSee('Compras realizadas')->assertSee('4 g')->assertSee('Bs 7.000')
            ->assertSee('95 %')->assertSee('Pepa')->assertSee('Asogue')
            ->assertSee($first->identifier->code)->assertSee($second->identifier->code);
        $this->assertSame(2, (int) DB::table('cash_movements')->where('source_type', 'receipt')->count());
    }

    public function test_editing_or_deactivating_a_client_keeps_receipt_snapshot_and_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '5000.00');
        $client = Client::query()->create($this->clientData());
        $receipt = app(CashReceiptService::class)->create($session, $worker, $this->purchaseData($client, 'joya', '1', '90', '100'));

        $this->actingAs($admin)->put(route('clients.update', $client), $this->clientData(['given_names' => 'Nombre Nuevo', 'ci' => $client->ci]))
            ->assertRedirect(route('clients.show', $client));
        $this->assertSame('María Elena Quispe Choque', $receipt->fresh()->customer_name);
        $this->patch(route('clients.toggle', $client), ['reason' => 'Cliente solicita pausa'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($client->fresh()->is_active);
        $this->assertSame(1, $client->receipts()->count());
        $this->get(route('clients.show', $client))->assertOk()->assertSee($receipt->identifier->code);
        $this->getJson(route('clients.search', ['q' => 'María']))->assertOk()->assertJsonCount(0, 'results');
        $this->assertDatabaseHas('cash_receipts', ['id' => $receipt->id, 'client_id' => $client->id, 'customer_name' => 'María Elena Quispe Choque']);
    }

    public function test_purchase_endpoint_requires_an_active_client(): void
    {
        $this->seed(DatabaseSeeder::class);
        $worker = User::query()->where('email', 'trabajador01@demo.local')->firstOrFail();
        $drawer = $worker->assignedCashDrawers()->firstOrFail();
        $session = app(CashSessionService::class)->open($worker, $drawer->id, (string) Str::uuid(), '1000.00');
        $this->actingAs($worker)->post(route('cash-receipts.store', $session), $this->purchaseData(null, 'pepa', '1', '95', '100'))
            ->assertSessionHasErrors('client_id');
        $this->assertSame(0, CashReceipt::query()->count());

        $client = Client::query()->create($this->clientData());
        $client->update(['is_active' => false]);
        $this->post(route('cash-receipts.store', $session), [...$this->purchaseData($client, 'pepa', '1', '95', '100'), 'client_id' => $client->id])
            ->assertSessionHasErrors('client_id');
        $this->assertSame(0, CashReceipt::query()->count());
    }

    private function clientData(array $overrides = []): array
    {
        return array_merge([
            'given_names' => 'María Elena',
            'paternal_surname' => 'Quispe',
            'maternal_surname' => 'Choque',
            'ci' => null,
            'phone' => '70012345',
            'department' => 'La Paz',
            'municipality' => 'El Alto',
            'association' => 'Cooperativa Demo',
            'activity' => 'productor_minero',
            'observations' => null,
        ], $overrides);
    }

    private function purchaseData(?Client $client, string $material, string $weight, string $purity, string $price): array
    {
        return [
            'customer_mode' => 'registered',
            'client_id' => $client?->id,
            'customer_name' => $client?->fullName() ?? '',
            'material_origin' => 'Murillo, La Paz',
            'items' => [['material' => $material, 'weight_grams' => $weight, 'gold_purity' => $purity, 'price_per_gram' => $price]],
            'payment_option' => 'full',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
