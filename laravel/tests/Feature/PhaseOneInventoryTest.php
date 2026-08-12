<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\Weighbridge;
use App\Models\WeighbridgeEntry;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOneInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_inbound_weighbridge_posts_scrap_once_and_exposes_posting_status(): void
    {
        $token = $this->token();
        $raw = RawMaterial::create(['name' => 'Aluminium Scrap', 'is_active' => true]);
        $variant = $raw->variants()->create(['name' => 'Clean', 'is_active' => true]);
        $bridge = Weighbridge::create(['name' => 'Main Scale', 'area' => 'Gate', 'is_active' => true]);

        $created = $this->withToken($token)->postJson('/api/v1/weighbridge-entries', [
            'external_id' => 'TRUCK-IN-1', 'weighbridge_id' => $bridge->id,
            'receipt_number' => 'WB-IN-1', 'truck_number' => 'GJ-01-AA-0001',
            'material_name' => 'Aluminium Scrap / Clean', 'entry_at' => '2026-08-12T09:00:00+05:30',
            'gross_weight' => 25000, 'tare_weight' => 0, 'status' => 'inside',
            'inventory_posting_required' => true,
        ])->assertCreated()->assertJsonPath('data.inventory_posting.status', 'not_ready');

        $entryId = $created->json('data.id');
        $this->assertDatabaseCount('inventory_transactions', 0);

        $this->withToken($token)->putJson('/api/v1/weighbridge-entries/'.$entryId, [
            'exit_at' => '2026-08-12T10:00:00+05:30', 'gross_weight' => 25000,
            'tare_weight' => 10000, 'inventory_posting_required' => true,
        ])->assertOk()->assertJsonPath('data.weights.net_kg', 15000)
            ->assertJsonPath('data.inventory_posting.status', 'pending');

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => '2026-08-12', 'reference_number' => 'WB-IN-1-STOCK',
            'weighbridge_entry_id' => $entryId, 'stock_category' => 'scrap', 'item_id' => $variant->id,
            'movement_type' => 'inward', 'source_module' => 'weighbridge_inward',
            'quantity' => 15000, 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('data.signed_quantity', 15000)
            ->assertJsonPath('data.source_module_label', 'Weighbridge inward');

        $this->assertDatabaseCount('inventory_transactions', 1);
        $this->withToken($token)->getJson('/api/v1/weighbridge-entries/'.$entryId)
            ->assertOk()->assertJsonPath('data.inventory_posting.status', 'posted')
            ->assertJsonPath('data.inventory_posting.transaction_count', 1);
    }

    public function test_scrap_yard_to_line_subtracts_and_line_return_adds_against_aggregate_scrap_stock(): void
    {
        $token = $this->token();
        $raw = RawMaterial::create(['name' => 'Aluminium Scrap', 'is_active' => true]);
        $variant = $raw->variants()->create(['name' => 'Mixed', 'is_active' => true]);
        $line = ProductionLine::create(['name' => 'Line 01', 'is_active' => true]);

        $this->postInventory($token, 'SCRAP-IN-1', $variant->id, 'inward', 1000, 'weighbridge_inward');
        $this->postInventory($token, 'SCRAP-ISSUE-1', $variant->id, 'used', 400, 'scrap_yard_to_line', $line->id)
            ->assertCreated()->assertJsonPath('data.signed_quantity', -400);
        $this->postInventory($token, 'SCRAP-RETURN-1', $variant->id, 'produced', 75, 'line_to_scrap_yard', $line->id)
            ->assertCreated()->assertJsonPath('data.signed_quantity', 75);

        $this->assertSame(675.0, StockService::currentStock('scrap', $variant->id));
        $this->assertDatabaseHas('inventory_transactions', [
            'reference_number' => 'SCRAP-ISSUE-1', 'movement_type' => 'used',
            'source_module' => 'scrap_yard_to_line', 'production_line_id' => $line->id,
        ]);
        $this->assertDatabaseHas('inventory_transactions', [
            'reference_number' => 'SCRAP-RETURN-1', 'movement_type' => 'produced',
            'source_module' => 'line_to_scrap_yard', 'production_line_id' => $line->id,
        ]);

        $this->postInventory($token, 'SCRAP-OVERDRAW-1', $variant->id, 'used', 676, 'scrap_yard_to_line', $line->id)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    public function test_admin_can_filter_source_modules_and_monitor_pending_weighbridge_postings(): void
    {
        $user = User::factory()->create();
        $raw = RawMaterial::create(['name' => 'Report Scrap', 'is_active' => true]);
        $variant = $raw->variants()->create(['name' => 'Clean', 'is_active' => true]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-12', 'reference_number' => 'REPORT-SCRAP-1',
            'stock_category' => 'scrap', 'item_id' => $variant->id, 'movement_type' => 'used',
            'source_module' => 'scrap_yard_to_line', 'quantity' => 25, 'unit' => 'kg',
        ]);
        WeighbridgeEntry::create([
            'receipt_number' => 'WB-PENDING-1', 'truck_number' => 'GJ-01-PENDING',
            'entry_at' => '2026-08-12 09:00:00', 'exit_at' => '2026-08-12 10:00:00',
            'gross_weight' => 100, 'tare_weight' => 20, 'net_weight' => 80,
            'status' => 'completed', 'inventory_posting_required' => true,
        ]);

        $this->actingAs($user)->get('/inventory?source=scrap_yard_to_line&movement=used')
            ->assertOk()->assertSee('REPORT-SCRAP-1')->assertSee('Scrap Yard to Line')
            ->assertSee('−25.000');
        $export = $this->actingAs($user)->get('/inventory/export?source=scrap_yard_to_line&movement=used')
            ->assertOk();
        $exportContent = $export->streamedContent();
        $this->assertStringContainsString('REPORT-SCRAP-1', $exportContent);
        $this->assertStringContainsString('Scrap Yard to Line', $exportContent);
        $this->assertStringContainsString('-25', $exportContent);
        $this->actingAs($user)->get('/weighbridge-reports?posting=pending')
            ->assertOk()->assertSee('WB-PENDING-1')->assertSee('Pending');
        $this->actingAs($user)->get('/')
            ->assertOk()->assertSee('1 completed weighbridge entry awaiting inventory posting');
    }

    private function postInventory(string $token, string $reference, int $itemId, string $movement, float $quantity, string $source, ?int $lineId = null)
    {
        return $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => '2026-08-12', 'reference_number' => $reference,
            'stock_category' => 'scrap', 'item_id' => $itemId, 'production_line_id' => $lineId,
            'movement_type' => $movement, 'source_module' => $source,
            'quantity' => $quantity, 'unit' => 'kg',
        ]);
    }

    private function token(): string
    {
        $user = User::factory()->create();
        $plain = 'phase_one_token';
        ApiToken::create([
            'user_id' => $user->id, 'name' => 'Phase one tests',
            'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addDay(),
        ]);

        return $plain;
    }
}
