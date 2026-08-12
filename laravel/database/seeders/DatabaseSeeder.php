<?php

namespace Database\Seeders;

use App\Models\BabyCoilProduct;
use App\Models\Customer;
use App\Models\DrossItem;
use App\Models\DrossType;
use App\Models\InventoryTransaction;
use App\Models\MotherCoilProduct;
use App\Models\ProductionLine;
use App\Models\RawMaterial;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@masterindia.in'],
            ['name' => 'Master India Admin', 'password' => Hash::make('ChangeMe@123')]
        );

        $motherStandard = MotherCoilProduct::create(['name' => 'Standard Aluminium Mother Coil']);
        $motherPremium = MotherCoilProduct::create(['name' => 'Premium Finish Mother Coil']);

        $white = DrossType::create(['name' => 'White Dross']);
        $black = DrossType::create(['name' => 'Black Dross']);
        $drossWhite = DrossItem::create(['name' => 'Furnace White Dross', 'dross_type_id' => $white->id]);
        $drossBlack = DrossItem::create(['name' => 'Remelt Black Dross', 'dross_type_id' => $black->id]);

        $lineOne = ProductionLine::create(['name' => 'Line 01 · Slitting', 'code' => 'PL01']);
        $lineOne->motherCoilProducts()->sync([$motherStandard->id, $motherPremium->id]);
        $lineOne->drossTypes()->sync([$white->id]);
        $lineTwo = ProductionLine::create(['name' => 'Line 02 · Recoiling', 'code' => 'PL02']);
        $lineTwo->motherCoilProducts()->sync([$motherStandard->id]);
        $lineTwo->drossTypes()->sync([$white->id, $black->id]);

        $raw = RawMaterial::create(['name' => 'Aluminium Coil Scrap']);
        $mixed = $raw->variants()->create(['name' => 'Mixed Grade']);
        $clean = $raw->variants()->create(['name' => 'Clean 1000 Series']);

        $baby250 = BabyCoilProduct::create(['name' => 'Baby Coil 250 mm']);
        $baby250->parameters()->createMany([
            ['name' => 'Thickness', 'value' => '0.50', 'unit' => 'mm'],
            ['name' => 'Width', 'value' => '250', 'unit' => 'mm'],
            ['name' => 'Grade', 'value' => 'AA 1100'],
        ]);
        $baby500 = BabyCoilProduct::create(['name' => 'Baby Coil 500 mm']);
        $baby500->parameters()->createMany([
            ['name' => 'Thickness', 'value' => '0.70', 'unit' => 'mm'],
            ['name' => 'Width', 'value' => '500', 'unit' => 'mm'],
        ]);

        Customer::create(['name' => 'Aarav Metal Works', 'phone' => '+91 98765 41001']);
        Customer::create(['name' => 'Shree Packaging Industries', 'phone' => '+91 98765 41002']);
        Supplier::create(['name' => 'Western Aluminium Supply', 'phone' => '+91 98765 42001', 'contact_person' => 'Rajesh Mehta', 'gst_number' => '24ABCDE1234F1Z5', 'address' => 'Ahmedabad, Gujarat']);
        Staff::create(['name' => 'Rohan Patel', 'phone' => '+91 98765 43001', 'designation' => 'Production Supervisor', 'employee_code' => 'MI-001']);
        Staff::create(['name' => 'Neha Sharma', 'phone' => '+91 98765 43002', 'designation' => 'Inventory Executive', 'employee_code' => 'MI-002']);

        $today = now()->startOfDay();
        $rows = [
            [-12, 'MI-RM-1001', 'scrap', $mixed->id, $lineOne->id, 'inward', 8450.000, 'Received mixed scrap lot'],
            [-10, 'MI-RM-1002', 'scrap', $clean->id, $lineTwo->id, 'inward', 5220.500, 'Clean grade inward'],
            [-8, 'MI-RM-1003', 'scrap', $mixed->id, $lineOne->id, 'used', 2140.000, 'Issued to Line 01'],
            [-7, 'MI-MC-2001', 'mother_coil', $motherStandard->id, $lineOne->id, 'produced', 3675.000, 'Mother coil production batch'],
            [-6, 'MI-MC-2002', 'mother_coil', $motherPremium->id, $lineOne->id, 'produced', 1850.000, 'Premium finish batch'],
            [-5, 'MI-BC-3001', 'baby_product', $baby250->id, $lineOne->id, 'produced', 1160.000, '250 mm output'],
            [-4, 'MI-BC-3002', 'baby_product', $baby500->id, $lineTwo->id, 'produced', 940.000, '500 mm output'],
            [-3, 'MI-BC-3003', 'baby_product', $baby250->id, $lineOne->id, 'outward', 380.000, 'Customer dispatch'],
            [-2, 'MI-DR-4001', 'dross', $drossWhite->id, $lineOne->id, 'produced', 420.750, 'Furnace recovery'],
            [-1, 'MI-DR-4002', 'dross', $drossBlack->id, $lineTwo->id, 'produced', 280.250, 'Remelt output'],
        ];
        foreach ($rows as [$offset, $reference, $category, $itemId, $lineId, $movement, $quantity, $remarks]) {
            InventoryTransaction::create([
                'transaction_date' => $today->copy()->addDays($offset), 'reference_number' => $reference,
                'stock_category' => $category, 'item_id' => $itemId, 'production_line_id' => $lineId,
                'movement_type' => $movement, 'quantity' => $quantity, 'unit' => 'kg', 'remarks' => $remarks,
                'created_by' => $admin->id,
            ]);
        }
    }
}
