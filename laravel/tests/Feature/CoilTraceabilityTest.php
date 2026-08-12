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

        $this->assertMatchesRegularExpression('/^PL07-MC-000001-\d{6}$/', $first);
        $this->assertMatchesRegularExpression('/^PL07-MC-000002-\d{6}$/', $second);

        $this->withToken($token)->postJson('/api/v1/inventory', [
            'transaction_date' => now()->toDateString(), 'reference_number' => 'TRACE-MC-1',
            'record_id' => $first, 'stock_category' => 'mother_coil', 'item_id' => $motherProduct->id,
            'production_line_id' => $line->id, 'movement_type' => 'produced', 'source_module' => 'line_output',
            'quantity' => 100, 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('data.record_id', $first);

        $baby = $this->withToken($token)->postJson('/api/v1/coil-identities/reserve', [
            'production_line_id' => $line->id, 'coil_type' => 'baby', 'parent_record_id' => $first,
        ])->assertCreated()->json('data.record_id');
        $this->assertMatchesRegularExpression('/^PL07-'.preg_quote($first, '/').'-BC-000001-\d{6}$/', $baby);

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
