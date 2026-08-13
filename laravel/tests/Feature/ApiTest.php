<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\BabyCoilProduct;
use App\Models\CustomLabel;
use App\Models\InventoryTransaction;
use App\Models\MotherCoilProduct;
use App\Models\User;
use App\Models\Weighbridge;
use App\Models\WeighbridgeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_use_token_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'api@example.com', 'password' => 'secret123']);
        $login = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'secret123', 'device_name' => 'Test app'])
            ->assertOk()->assertJsonPath('user.email', $user->email)->assertJsonStructure(['token', 'expires_at']);

        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_api_requires_a_bearer_token(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }

    public function test_api_can_store_and_get_inventory_data(): void
    {
        $token = $this->token();
        $product = BabyCoilProduct::create(['name' => 'API Baby Coil', 'is_active' => true]);
        $bridge = Weighbridge::create(['name' => 'Inventory API Scale', 'area' => 'API Yard', 'is_active' => true]);
        $weighbridgeEntry = WeighbridgeEntry::create([
            'weighbridge_id' => $bridge->id, 'receipt_number' => 'WB-API-INV-1', 'truck_number' => 'GJ-API-1001',
            'entry_at' => '2026-07-20 09:00:00', 'gross_weight' => 30, 'tare_weight' => 4.5,
            'net_weight' => 25.5, 'status' => 'inside',
        ]);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => '2026-07-20', 'reference_number' => 'API-TEST-001',
            'weighbridge_entry_id' => $weighbridgeEntry->id, 'invoice_number' => 'INV-API-001',
            'stock_category' => 'baby_product', 'item_id' => $product->id,
            'movement_type' => 'inward', 'quantity' => 25.5, 'unit' => 'kg',
            'gross_weight_kg' => 30, 'tare_weight_kg' => 4.5, 'net_weight_kg' => 25.5,
            'remarks' => 'Automated API test',
        ])->assertCreated()->assertJsonPath('data.reference', 'API-TEST-001')
            ->assertJsonPath('data.invoice_number', 'INV-API-001')
            ->assertJsonPath('data.weighbridge_entry.receipt_number', 'WB-API-INV-1')
            ->assertJsonPath('data.weighbridge_entry.net_weight_kg', 25.5)
            ->assertJsonPath('data.weights.gross_weight_kg', 30)
            ->assertJsonPath('data.weights.tare_weight_kg', 4.5)
            ->assertJsonPath('data.weights.net_weight_kg', 25.5);

        $this->withToken($token)->getJson('/api/v1/inventory?search=API-TEST-001')
            ->assertOk()->assertJsonPath('data.0.item.name', 'API Baby Coil');
        $this->withToken($token)->getJson('/api/v1/dashboard')
            ->assertOk()->assertJsonPath('data.totals.baby_product.quantity', 25.5);

        $motherProduct = MotherCoilProduct::create(['name' => 'API Mother Coil', 'is_active' => true]);
        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => '2026-08-11', 'reference_number' => 'MI-12345',
            'invoice_number' => 'Standard Aluminium Mother Coil', 'stock_category' => 'mother_coil',
            'item_id' => $motherProduct->id, 'movement_type' => 'produced', 'quantity' => 0.040, 'unit' => 'kg',
            '_transaction' => [
                'id' => 'MC-HL8IZV5WRQ-777B', 'gross' => 0.050, 'tare' => 0.010, 'net' => 0.040,
            ],
            'remarks' => 'Line Output · Standard Aluminium Mother Coil',
        ])->assertCreated()
            ->assertJsonPath('data.record_id', 'MC-HL8IZV5WRQ-777B')
            ->assertJsonPath('data.weights.gross_weight_kg', 0.05)
            ->assertJsonPath('data.weights.tare_weight_kg', 0.01)
            ->assertJsonPath('data.weights.net_weight_kg', 0.04);
        $this->assertDatabaseHas('inventory_transactions', [
            'reference_number' => 'MI-12345', 'record_id' => 'MC-HL8IZV5WRQ-777B',
            'gross_weight' => 0.050, 'tare_weight' => 0.010, 'net_weight' => 0.040,
        ]);
        $this->withToken($token)->getJson('/api/v1/inventory/available-mother-coils')
            ->assertOk()->assertJsonPath('data.0.record_id', 'MC-HL8IZV5WRQ-777B');

        InventoryTransaction::create([
            'transaction_date' => '2026-08-11', 'reference_number' => 'API-CONSUME-MC-001',
            'stock_category' => 'baby_product', 'item_id' => $product->id, 'movement_type' => 'produced',
            'quantity' => 0.040, 'unit' => 'kg', 'remarks' => 'Baby Inward · MC-HL8IZV5WRQ-777B',
        ]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-11', 'reference_number' => 'API-CONSUME-MC-001-MC',
            'record_id' => 'BC-HL8IZV5WRQ-777B-MC', 'parent_record_id' => 'MC-HL8IZV5WRQ-777B',
            'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id, 'movement_type' => 'outward',
            'quantity' => 0.040, 'unit' => 'kg', 'remarks' => 'Baby Inward · Mother Coil MC-HL8IZV5WRQ-777B',
        ]);
        $this->withToken($token)->getJson('/api/v1/inventory/available-mother-coils')
            ->assertOk()->assertJsonMissing(['record_id' => 'MC-HL8IZV5WRQ-777B']);

        InventoryTransaction::create([
            'transaction_date' => '2026-07-20', 'reference_number' => 'API-PAIR-MC', 'invoice_number' => 'MC-API-PAIR',
            'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id, 'movement_type' => 'outward',
            'quantity' => 30, 'unit' => 'kg', 'remarks' => 'Baby Inward · Mother Coil MC-API-PAIR',
        ]);
        $pairedBaby = InventoryTransaction::create([
            'transaction_date' => '2026-07-20', 'reference_number' => 'API-PAIR', 'invoice_number' => 'MC-API-PAIR',
            'stock_category' => 'baby_product', 'item_id' => $product->id, 'movement_type' => 'produced',
            'quantity' => 25.5, 'unit' => 'kg', 'remarks' => 'Baby Inward · MC-API-PAIR',
        ]);
        $this->withToken($token)->getJson('/api/v1/inventory/'.$pairedBaby->id)
            ->assertOk()->assertJsonPath('data.weights.gross_weight_kg', 30)
            ->assertJsonPath('data.weights.tare_weight_kg', 4.5)
            ->assertJsonPath('data.weights.net_weight_kg', 25.5);
    }

    public function test_api_can_manage_master_and_product_records(): void
    {
        $token = $this->token();
        $created = $this->withToken($token)->postJson('/api/v1/masters/weighbridges', [
            'name' => 'API Weighbridge', 'area' => 'North Yard',
        ])->assertCreated()->assertJsonPath('data.area', 'North Yard');
        $id = $created->json('data.id');

        $this->withToken($token)->putJson('/api/v1/masters/weighbridges/'.$id, [
            'name' => 'API Weighbridge Updated', 'area' => 'South Yard', 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.area', 'South Yard');
        $this->withToken($token)->getJson('/api/v1/masters/weighbridges')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->deleteJson('/api/v1/masters/weighbridges/'.$id)->assertOk();

        $this->withToken($token)->postJson('/api/v1/baby-products', [
            'name' => 'API Product', 'parameters' => [['name' => 'Width', 'value' => '400', 'unit' => 'mm']],
        ])->assertCreated()->assertJsonPath('data.parameters.0.value', '400');
    }

    public function test_api_can_group_inventory_entries_into_a_started_and_completed_transaction(): void
    {
        $token = $this->token();
        $mother = MotherCoilProduct::create(['name' => 'Grouped Mother Coil', 'is_active' => true]);
        $baby = BabyCoilProduct::create(['name' => 'Grouped Baby Coil', 'is_active' => true]);

        $started = $this->withToken($token)->postJson('/api/v1/transaction-groups/start', [
            'transaction_id' => 'TXN-APP-1001',
            'started_at' => '2026-08-11T10:00:00+05:30',
            'remarks' => 'Production shift transaction',
        ])->assertCreated()
            ->assertJsonPath('data.transaction_id', 'TXN-APP-1001')
            ->assertJsonPath('data.status', 'active');
        $this->assertSame(0, $started->json('data.entry_count'));

        $this->withToken($token)->postJson('/api/v1/transaction-groups/TXN-APP-1001/entries', [
            'transaction_date' => '2026-08-11', 'reference_number' => 'GROUP-MC-001',
            'stock_category' => 'mother_coil', 'item_id' => $mother->id,
            'movement_type' => 'produced', 'quantity' => 100, 'unit' => 'kg',
            'gross' => 110, 'tare' => 10, 'net' => 100,
        ])->assertCreated()->assertJsonPath('data.transaction_id', 'TXN-APP-1001')
            ->assertJsonPath('data.weights.gross_weight_kg', 110)
            ->assertJsonPath('data.weights.tare_weight_kg', 10)
            ->assertJsonPath('data.weights.net_weight_kg', 100);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_id' => 'TXN-APP-1001',
            'transaction_date' => '2026-08-11', 'reference_number' => 'GROUP-BC-001',
            'stock_category' => 'baby_product', 'item_id' => $baby->id,
            'movement_type' => 'produced', 'quantity' => 80, 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('data.transaction_id', 'TXN-APP-1001');

        $this->withToken($token)->getJson('/api/v1/transaction-groups/TXN-APP-1001')
            ->assertOk()->assertJsonPath('data.entry_count', 2)
            ->assertJsonCount(2, 'data.summary');
        $this->withToken($token)->getJson('/api/v1/transaction-groups/TXN-APP-1001/entries?category=mother_coil')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', 'GROUP-MC-001');
        $this->withToken($token)->getJson('/api/v1/transaction-groups?status=active&category=baby_product')
            ->assertOk()->assertJsonPath('data.0.transaction_id', 'TXN-APP-1001');

        $this->withToken($token)->postJson('/api/v1/transaction-groups/TXN-APP-1001/stop', [
            'completed_at' => '2026-08-11T11:00:00+05:30',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->withToken($token)->postJson('/api/v1/transaction-groups/TXN-APP-1001/entries', [
            'transaction_date' => '2026-08-11', 'reference_number' => 'GROUP-LATE-001',
            'stock_category' => 'baby_product', 'item_id' => $baby->id,
            'movement_type' => 'produced', 'quantity' => 10, 'unit' => 'kg',
        ])->assertStatus(409);
    }

    public function test_api_can_get_saved_custom_label_list(): void
    {
        $token = $this->token();
        CustomLabel::create([
            'name' => 'API Product Label',
            'width_mm' => 75,
            'height_mm' => 50,
            'border_style' => 'solid',
            'border_width' => 1,
            'border_color' => '#172033',
            'background_color' => '#ffffff',
            'elements' => [[
                'id' => 'weight-1',
                'type' => 'weight',
                'attribute_name' => 'Net Weight',
                'value' => '250.000 kg',
                'text' => 'Net Weight: 250.000 kg',
                'x' => 10,
                'y' => 20,
                'width' => 70,
                'font_size' => 14,
                'font_weight' => 700,
                'text_align' => 'left',
            ]],
        ]);

        $this->withToken($token)->getJson('/api/v1/custom-labels?size=75x50')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'API Product Label')
            ->assertJsonPath('data.0.size.key', '75x50')
            ->assertJsonPath('data.0.elements.0.attribute_name', 'Net Weight')
            ->assertJsonPath('data.0.elements.0.value', '250.000 kg');
    }

    public function test_api_can_sync_weighbridge_entry_and_calculates_net_weight(): void
    {
        $token = $this->token();
        $bridge = Weighbridge::create(['name' => 'App Scale', 'area' => 'Gate 1', 'is_active' => true]);
        $payload = [
            'external_id' => 'local-501', 'weighbridge_id' => $bridge->id,
            'receipt_number' => 'APP-WB-501', 'truck_number' => 'RJ-14-TK-5001',
            'driver_name' => 'Ravi', 'party_name' => 'ABC Metals', 'material_name' => 'Coil Scrap',
            'entry_at' => '2026-08-10T09:00:00+05:30', 'exit_at' => '2026-08-10T10:00:00+05:30',
            'gross_weight' => 30250.500, 'tare_weight' => 10200.250,
        ];

        $this->withToken($token)->postJson('/api/v1/weighbridge-entries', $payload)
            ->assertCreated()->assertJsonPath('data.weights.net_kg', 20050.25)->assertJsonPath('data.status.key', 'completed');
        $entryId = $this->withToken($token)->getJson('/api/v1/weighbridge-entries?search=APP-WB-501')->json('data.0.id');
        $this->withToken($token)->putJson('/api/v1/weighbridge-entries/'.$entryId, ['remarks' => 'Exit verified'])
            ->assertOk()->assertJsonPath('data.remarks', 'Exit verified');
        $this->withToken($token)->postJson('/api/v1/weighbridge-entries', $payload)
            ->assertOk()->assertJsonPath('message', 'Weighbridge entry synced successfully.');
        $this->withToken($token)->getJson('/api/v1/weighbridge-entries/stats')
            ->assertOk()->assertJsonPath('data.total_entries', 1)->assertJsonPath('data.exit_completed', 1);
    }

    private function token(): string
    {
        $user = User::factory()->create(); $plain = 'mi_test_token';
        ApiToken::create(['user_id' => $user->id, 'name' => 'Tests', 'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addDay()]);
        return $plain;
    }
}
