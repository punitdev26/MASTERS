<?php

namespace Tests\Feature;

use App\Models\BabyCoilProduct;
use App\Models\DrossType;
use App\Models\MotherCoilProduct;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\CoilIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoilTraceabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_generates_sequential_mother_and_parent_linked_baby_coil_ids(): void
    {
        $token = $this->token();
        $line = ProductionLine::create(['name' => 'Trace Line', 'code' => 'PL07', 'is_active' => true]);
        $motherProduct = MotherCoilProduct::create(['name' => 'Trace Mother', 'is_active' => true]);
        $babyProduct = BabyCoilProduct::create(['name' => 'Trace Baby', 'is_active' => true]);

        $first = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'mother',
        ])->assertCreated()->json('data.record_id');
        $second = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'mother',
        ])->assertCreated()->json('data.record_id');

        $this->assertMatchesRegularExpression('/^PL07MC\d{6}1$/', $first);
        $this->assertMatchesRegularExpression('/^PL07MC\d{6}2$/', $second);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'TRACE-MC-1',
            'record_id' => $first, 'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'line_output',
            'quantity' => 100, 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('data.record_id', $first);

        $baby = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'baby', 'parent_record_id' => $first,
        ])->assertCreated()->json('data.record_id');
        $this->assertMatchesRegularExpression('/^PL07BC\d{6}1$/', $baby);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'TRACE-BC-1',
            'record_id' => $baby, 'parent_record_id' => $first,
            'stock_category' => 'baby_product', 'item_id' => $babyProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'baby_inward',
            'quantity' => 90, 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('data.parent_record_id', $first)
            ->assertJsonPath('data.source_mother_coil_record_id', $first);

        $this->assertDatabaseHas('inventory_transactions', ['record_id' => $baby, 'parent_record_id' => $first]);
    }

    public function test_mother_coil_balance_can_move_to_baby_and_scrap_by_selected_coil(): void
    {
        $token = $this->token();
        $line = ProductionLine::create(['name' => 'Scrap Line', 'code' => '1', 'is_active' => true]);
        $motherProduct = MotherCoilProduct::create(['name' => 'Balance Mother', 'is_active' => true]);
        $babyProduct = BabyCoilProduct::create(['name' => 'Balance Baby', 'is_active' => true]);
        $raw = \App\Models\RawMaterial::create(['name' => 'Production Scrap', 'is_active' => true]);
        $scrap = $raw->variants()->create(['name' => 'MC Breakdown', 'is_active' => true]);

        $motherId = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'mother',
        ])->assertCreated()->json('data.record_id');

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'BAL-MC-1',
            'record_id' => $motherId, 'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'line_output',
            'quantity' => 1000, 'unit' => 'kg',
        ])->assertCreated();

        $babyId = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'baby', 'parent_record_id' => $motherId,
        ])->assertCreated()->json('data.record_id');

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'BAL-BC-1',
            'record_id' => $babyId, 'parent_record_id' => $motherId,
            'stock_category' => 'baby_product', 'item_id' => $babyProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'baby_inward',
            'quantity' => 800, 'unit' => 'kg',
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'BAL-BC-1-MC',
            'record_id' => $babyId.'-MC', 'parent_record_id' => $motherId,
            'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'outward', 'source_module' => 'baby_inward_mother_consumption',
            'quantity' => 800, 'unit' => 'kg',
        ])->assertCreated();

        $this->withToken($token)->getJson('/api/v1/inventory/available-mother-coils')
            ->assertOk()->assertJsonPath('data.0.record_id', $motherId)
            ->assertJsonPath('data.0.remaining_quantity', 200);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'BAL-SCRAP-1',
            'record_id' => 'SCRAP-FROM-'.$motherId, 'parent_record_id' => $motherId,
            'stock_category' => 'scrap', 'item_id' => $scrap->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'line_to_scrap_yard',
            'quantity' => 200, 'unit' => 'kg',
        ])->assertCreated();

        $this->assertSame(0.0, \App\Services\StockService::currentStockForRecord('mother_coil', $motherId));
        $this->assertDatabaseHas('inventory_transactions', [
            'reference_number' => 'BAL-SCRAP-1-MC-SCRAP',
            'parent_record_id' => $motherId,
            'stock_category' => 'mother_coil',
            'movement_type' => 'used',
            'source_module' => 'line_to_scrap_yard_mother_consumption',
            'quantity' => 200,
        ]);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'BAL-SCRAP-OVER',
            'record_id' => 'SCRAP-OVER-'.$motherId, 'parent_record_id' => $motherId,
            'stock_category' => 'scrap', 'item_id' => $scrap->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'line_to_scrap_yard',
            'quantity' => 1, 'unit' => 'kg',
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    public function test_line_code_is_unique_and_locked_after_coil_id_reservation(): void
    {
        $user = User::factory()->create();
        $line = ProductionLine::create(['name' => 'Locked Line', 'code' => 'LOCK1', 'is_active' => true]);
        $mother = MotherCoilProduct::create(['name' => 'Locked Mother', 'is_active' => true]);
        $dross = DrossType::create(['name' => 'Locked Dross', 'is_active' => true]);
        $line->motherCoilProducts()->sync([$mother->id]);
        $line->drossTypes()->sync([$dross->id]);

        app(CoilIdentityService::class)->reserve($line, 'mother', null, $user);

        $this->actingAs($user)->put('/production-lines/'.$line->id, [
            'name' => $line->name, 'code' => 'CHANGED', 'is_active' => '1',
            'mother_coil_products' => [$mother->id], 'dross_types' => [$dross->id],
        ])->assertSessionHasErrors('code');
        $this->assertSame('LOCK1', $line->fresh()->code);
    }

    private function token(): string
    {
        $user = User::factory()->create();

        return $this->postJson('/api/v1/login', [
            'email' => $user->email, 'password' => 'password', 'device_name' => 'Trace test',
        ])->json('token');
    }
}
