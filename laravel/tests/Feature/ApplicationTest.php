<?php

namespace Tests\Feature;

use App\Models\BabyCoilProduct;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionGroup;
use App\Models\MetalAlloy;
use App\Models\MotherCoilProduct;
use App\Models\ProductionLine;
use App\Models\User;
use App\Models\Weighbridge;
use App\Models\WeighbridgeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_admin_can_open_dashboard_and_master_screens(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk()->assertSee('Stock overview');
        $this->actingAs($user)->get('/baby-products')->assertOk()->assertSee('Baby Coil Products');
        $this->actingAs($user)->get('/inventory')->assertOk()->assertSee('Bucket summary');
    }

    public function test_admin_can_create_baby_coil_product_with_parameters(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post('/baby-products', [
            'name' => 'Test Baby Coil', 'is_active' => '1',
            'parameters' => [['name' => 'Width', 'value' => '300, 350, 400', 'unit' => 'mm']],
        ]);

        $response->assertRedirect('/baby-products');
        $product = BabyCoilProduct::with('parameters')->first();
        $this->assertSame('Test Baby Coil', $product->name);
        $this->assertSame('Width', $product->parameters->first()->name);
        $this->assertSame('300, 350, 400', $product->parameters->first()->value);
    }

    public function test_admin_can_manage_weighbridge_and_metal_alloy_masters(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/masters/weighbridges')->assertOk()->assertSee('Create Weighbridge');
        $this->actingAs($user)->post('/masters/weighbridges', [
            'name' => 'Main Weighbridge', 'area' => 'Receiving Yard', 'is_active' => '1',
        ])->assertRedirect('/masters/weighbridges');

        $this->actingAs($user)->get('/masters/metal-alloys')->assertOk()->assertSee('Metal Alloys');
        $this->actingAs($user)->post('/masters/metal-alloys', [
            'name' => 'Aluminium 1100', 'code_number' => 'AA-1100', 'is_active' => '1',
        ])->assertRedirect('/masters/metal-alloys');

        $this->assertSame('Receiving Yard', Weighbridge::first()->area);
        $this->assertSame('AA-1100', MetalAlloy::first()->code_number);
    }

    public function test_user_can_filter_weighbridge_report_and_download_pdf_receipt(): void
    {
        $user = User::factory()->create();
        $bridge = Weighbridge::create(['name' => 'Main Scale', 'area' => 'North Yard', 'is_active' => true]);
        $entry = WeighbridgeEntry::create([
            'weighbridge_id' => $bridge->id, 'receipt_number' => 'WB-1001', 'truck_number' => 'GJ-01-AB-1234',
            'entry_at' => '2026-08-10 09:00:00', 'exit_at' => '2026-08-10 10:00:00',
            'gross_weight' => 28000, 'tare_weight' => 9000, 'net_weight' => 19000,
            'status' => 'completed', 'party_name' => 'Test Supplier', 'material_name' => 'Aluminium Scrap',
        ]);

        $this->actingAs($user)->get('/weighbridge-reports?search=GJ-01')
            ->assertOk()->assertSee('GJ-01-AB-1234')->assertSee('19,000.000');
        $this->actingAs($user)->get('/weighbridge-reports/'.$entry->id.'/receipt')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false)
            ->assertSee('WEIGHBRIDGE RECEIPT')->assertSee('WEIGHT SUMMARY')->assertSee('SYSTEM VERIFIED');
    }

    public function test_admin_can_import_opening_stock_and_clear_inventory_without_master_data(): void
    {
        $user = User::factory()->create();
        $line = ProductionLine::create(['name' => 'Import Line', 'code' => '1', 'is_active' => true]);
        $mother = MotherCoilProduct::create(['name' => 'Import Mother', 'is_active' => true]);

        $template = $this->actingAs($user)->get('/inventory/import-template/mother-coil')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Coil No', $template);
        $this->assertStringContainsString('Alloy,Size,OD,WT', $template);

        $path = tempnam(sys_get_temp_dir(), 'opening-stock');
        file_put_contents($path, "Coil No,Alloy,Size,OD,WT\n1260812045,8011,250 MM,1200,1000\n");
        $file = new UploadedFile($path, 'opening-stock.csv', 'text/csv', null, true);

        $this->actingAs($user)->post('/inventory/import-opening-stock', [
            'category' => 'mother_coil',
            'item_id' => $mother->id,
            'production_line_id' => $line->id,
            'stock_file' => $file,
        ])->assertRedirect('/inventory')->assertSessionHas('success');

        $this->assertDatabaseHas('inventory_transactions', [
            'record_id' => '1260812045',
            'stock_category' => 'mother_coil',
            'quantity' => 1000,
            'source_module' => 'admin_inventory',
        ]);
        $next = app(\App\Services\CoilIdentityService::class)->reserve($line, 'mother', null, $user);
        $this->assertSame(now()->format('ymd'), $next['date']);
        $this->assertSame(46, $next['serial_number']);
        $this->assertSame('1260813046', $next['record_id']);

        $this->actingAs($user)->delete('/inventory/clear', [
            'confirmation' => 'CLEAR INVENTORY',
        ])->assertRedirect('/inventory')->assertSessionHas('success');

        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->assertDatabaseHas('mother_coil_products', ['id' => $mother->id, 'name' => 'Import Mother']);
        $this->assertDatabaseHas('production_lines', ['id' => $line->id, 'name' => 'Import Line']);
    }

    public function test_user_can_open_detailed_inventory_and_export_dispatch_reports(): void
    {
        $user = User::factory()->create();
        $line = ProductionLine::create(['name' => 'Report Line', 'is_active' => true]);
        $motherCoil = MotherCoilProduct::create(['name' => 'Report Mother Coil', 'is_active' => true]);
        $babyCoil = BabyCoilProduct::create(['name' => 'Report Baby Coil', 'is_active' => true]);
        $bridge = Weighbridge::create(['name' => 'Dispatch Scale', 'area' => 'Dispatch Gate', 'is_active' => true]);
        $weighment = WeighbridgeEntry::create([
            'weighbridge_id' => $bridge->id, 'receipt_number' => 'WB-DP-901', 'truck_number' => 'GJ-01-TR-9001',
            'entry_at' => '2026-08-10 08:30:00', 'exit_at' => '2026-08-10 10:30:00',
            'gross_weight' => 10250, 'tare_weight' => 10000, 'net_weight' => 250, 'status' => 'completed',
        ]);
        $group = InventoryTransactionGroup::create([
            'transaction_id' => 'TXN-REPORT-900', 'status' => 'completed',
            'started_at' => '2026-08-09 08:00:00', 'completed_at' => '2026-08-09 09:00:00',
            'created_by' => $user->id,
        ]);
        $inward = InventoryTransaction::create([
            'transaction_date' => '2026-08-09', 'reference_number' => 'MC-IN-900', 'stock_category' => 'mother_coil',
            'item_id' => $motherCoil->id, 'production_line_id' => $line->id, 'movement_type' => 'inward',
            'quantity' => 1000, 'unit' => 'kg', 'remarks' => 'Baby Inward · MC-HKTES8S7WN-E864', 'created_by' => $user->id,
        ]);
        InventoryTransaction::create([
            'transaction_group_id' => $group->id, 'transaction_date' => '2026-08-09', 'reference_number' => 'MI-RECORD-001',
            'record_id' => 'MC-LINE-OUTPUT-001', 'invoice_number' => 'MC-HKTDKV27L8-2246', 'stock_category' => 'mother_coil',
            'item_id' => $motherCoil->id, 'production_line_id' => $line->id, 'movement_type' => 'inward',
            'quantity' => 500, 'gross_weight' => 510, 'tare_weight' => 10, 'net_weight' => 500,
            'unit' => 'kg', 'remarks' => 'Mother Coil inward', 'created_by' => $user->id,
        ]);
        $dispatch = InventoryTransaction::create([
            'transaction_date' => '2026-08-10', 'reference_number' => 'MC-DP-901', 'stock_category' => 'mother_coil',
            'weighbridge_entry_id' => $weighment->id, 'invoice_number' => 'INV-DP-901',
            'item_id' => $motherCoil->id, 'production_line_id' => $line->id, 'movement_type' => 'outward',
            'quantity' => 250, 'unit' => 'kg', 'remarks' => 'Customer dispatch', 'created_by' => $user->id,
        ]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-10', 'reference_number' => 'MI-08176', 'stock_category' => 'mother_coil',
            'item_id' => $motherCoil->id, 'movement_type' => 'outward', 'quantity' => 10, 'unit' => 'kg',
            'remarks' => 'Dispatch · DSP-8176', 'created_by' => $user->id,
        ]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-10', 'reference_number' => 'MI-PAIR-MC', 'invoice_number' => 'MC-CONSUMED-001',
            'stock_category' => 'mother_coil', 'item_id' => $motherCoil->id, 'production_line_id' => $line->id,
            'movement_type' => 'outward', 'quantity' => 58, 'unit' => 'kg',
            'remarks' => 'Baby Inward · Mother Coil MC-CONSUMED-001 · BC-NEW-001', 'created_by' => $user->id,
        ]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-10', 'reference_number' => 'MI-PAIR', 'invoice_number' => 'MC-CONSUMED-001',
            'stock_category' => 'baby_product', 'item_id' => $babyCoil->id, 'production_line_id' => $line->id,
            'movement_type' => 'produced', 'quantity' => 52, 'unit' => 'kg',
            'remarks' => 'Baby Inward · MC-CONSUMED-001', 'created_by' => $user->id,
        ]);

        InventoryTransaction::create([
            'transaction_date' => '2026-08-09', 'reference_number' => 'MI-CONSUMED-OUTPUT',
            'record_id' => 'MC-CONSUMED-OUTPUT-900', 'invoice_number' => 'Report Mother Coil',
            'stock_category' => 'mother_coil', 'item_id' => $motherCoil->id, 'production_line_id' => $line->id,
            'movement_type' => 'produced', 'quantity' => 60, 'gross_weight' => 65, 'tare_weight' => 5,
            'net_weight' => 60, 'unit' => 'kg', 'remarks' => 'Line Output', 'created_by' => $user->id,
        ]);
        InventoryTransaction::create([
            'transaction_date' => '2026-08-10', 'reference_number' => 'MI-CONSUMED-BABY',
            'invoice_number' => 'MC-CONSUMED-OUTPUT-900', 'stock_category' => 'baby_product',
            'item_id' => $babyCoil->id, 'production_line_id' => $line->id, 'movement_type' => 'produced',
            'quantity' => 55, 'unit' => 'kg', 'remarks' => 'Baby Inward - MC-CONSUMED-OUTPUT-900', 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->get('/inventory-reports/mother-coil?movement=outward&search=Report')
            ->assertOk()->assertSee('Mother Coil Inventory')->assertDontSee('WB-DP-901')
            ->assertDontSee('<th>Receipt</th>', false)->assertDontSee('<th>Invoice</th>', false);
        $this->actingAs($user)->get('/inventory-reports/mother-coil?movement=inward&from=2026-08-09&to=2026-08-09')
            ->assertOk()->assertSee('MC-HKTES8S7WN-E864')->assertSee('Baby Inward')->assertDontSee('Baby Inward · MC-HKTES8S7WN-E864')
            ->assertSee('MC-LINE-OUTPUT-001')->assertDontSee('MI-RECORD-001')->assertSee('510.000')->assertSee('10.000')->assertSee('500.000')
            ->assertSee('TXN-REPORT-900')->assertSee('Completed')
            ->assertSee('type="date" name="from"', false)->assertSee('type="date" name="to"', false);
        $this->actingAs($user)->get('/inventory-reports/mother-coil?transaction_id=TXN-REPORT-900')
            ->assertOk()->assertSee('MC-LINE-OUTPUT-001')->assertDontSee('MC-HKTES8S7WN-E864')
            ->assertSee('transaction-pdf-download-start')->assertSee('data-transaction-toggle', false)
            ->assertSee('Production transaction')->assertDontSee('Download row PDF');
        $this->actingAs($user)->get('/inventory-reports/mother-coil/transaction/TXN-REPORT-900/pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
        $this->actingAs($user)->get('/inventory-reports/mother-coil?search=MI-PAIR')
            ->assertOk()->assertDontSee('MC-CONSUMED-001')->assertDontSee('MI-PAIR-MC');
        $this->actingAs($user)->get('/inventory-reports/mother-coil?search=MC-CONSUMED-OUTPUT-900')
            ->assertOk()->assertDontSee('<strong>MC-CONSUMED-OUTPUT-900</strong>', false);
        $this->actingAs($user)->get('/inventory-reports/baby-coil?search=MI-PAIR')
            ->assertOk()->assertSee('MC-CONSUMED-001')->assertSee('Consumed mother coil')->assertSee('58.000')->assertSee('6.000')->assertSee('52.000');
        $this->actingAs($user)->get('/inventory-reports/mother-coil/export?movement=outward')
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->assertDontSee('Receipt Number')->assertDontSee('Invoice Number')->assertDontSee('Truck Number');
        $this->actingAs($user)->get('/inventory-reports/mother-coil/export/pdf?movement=outward&product=Report')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($user)->get('/inventory-reports/mother-coil/'.$dispatch->id.'/receipt')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($user)->get('/dispatch-reports?search=MC-DP-901')
            ->assertOk()->assertSee('Dispatch Reports')->assertSee('MC-DP-901')->assertDontSee('WB-DP-901')->assertDontSee('GJ-01-TR-9001')
            ->assertDontSee('<th>Receipt</th>', false)->assertDontSee('<th>Invoice</th>', false);
        $this->actingAs($user)->get('/dispatch-reports?receipt=WB-DP-901&invoice=INV-DP-901&truck=GJ-01&net_min=249&net_max=251')
            ->assertOk()->assertSee('MC-DP-901');
        $this->actingAs($user)->get('/dispatch-reports?receipt=not-found')
            ->assertOk()->assertDontSee('MC-DP-901');
        $this->actingAs($user)->get('/dispatch-reports?receipt=MI-08176&invoice=DSP-8176')
            ->assertOk()->assertSee('MI-08176')->assertDontSee('Dispatch · DSP-8176');
        $this->actingAs($user)->get('/dispatch-reports/export/excel')
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
        $this->actingAs($user)->get('/dispatch-reports/export/pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($user)->get('/dispatch-reports/'.$dispatch->id.'/receipt')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
