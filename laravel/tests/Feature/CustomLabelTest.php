<?php

namespace Tests\Feature;

use App\Models\BabyCoilProduct;
use App\Models\CustomLabel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_list_and_delete_custom_label(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $product = BabyCoilProduct::create(['name' => 'Baby Coil 250 mm', 'is_active' => true]);
        $product->parameters()->create(['name' => 'Grade', 'value' => 'AA 1100']);
        $product->parameters()->create(['name' => 'Thickness', 'value' => '0.50, 1, 30', 'unit' => 'mm']);
        $product->parameters()->create(['name' => 'Width', 'value' => '250', 'unit' => 'mm']);
        $secondProduct = BabyCoilProduct::create(['name' => 'Baby Coil 500 mm', 'is_active' => true]);
        $secondProduct->parameters()->create(['name' => 'Thickness', 'value' => '0.70', 'unit' => 'mm']);
        $secondProduct->parameters()->create(['name' => 'Width', 'value' => '500', 'unit' => 'mm']);
        $elements = json_encode([
            [
                'id' => 'product-1', 'type' => 'product_name', 'attribute_name' => 'Product', 'value' => 'Baby Coil 250 mm',
                'x' => 10, 'y' => 15, 'width' => 70, 'font_size' => 18,
                'font_weight' => 800, 'text_align' => 'center',
            ],
            [
                'id' => 'material-1', 'type' => 'material', 'attribute_name' => 'Material', 'value' => 'Aluminium Coil Scrap',
                'x' => 10, 'y' => 35, 'width' => 70, 'font_size' => 13,
                'font_weight' => 600, 'text_align' => 'left',
            ],
            [
                'id' => 'variant-1', 'type' => 'variant', 'attribute_name' => 'Variant', 'value' => 'Clean 1000 Series',
                'x' => 10, 'y' => 50, 'width' => 70, 'font_size' => 13,
                'font_weight' => 600, 'text_align' => 'left',
            ],
            [
                'id' => 'weight-1', 'type' => 'weight', 'attribute_name' => 'Net Weight', 'value' => '250.000 kg',
                'x' => 10, 'y' => 65, 'width' => 70, 'font_size' => 14,
                'font_weight' => 700, 'text_align' => 'left',
            ],
            [
                'id' => 'parameter-1', 'type' => 'product_parameter_'.substr(md5('thickness'), 0, 16), 'attribute_name' => 'Thickness', 'value' => '',
                'x' => 10, 'y' => 73, 'width' => 70, 'font_size' => 14,
                'font_weight' => 700, 'text_align' => 'left',
            ],
            [
                'id' => 'barcode-1', 'type' => 'barcode', 'attribute_name' => 'Barcode', 'value' => '||||| 001245 |||||',
                'x' => 10, 'y' => 80, 'width' => 70, 'font_size' => 14,
                'font_weight' => 600, 'text_align' => 'center',
            ],
        ]);

        $parameterPage = $this->actingAs($admin)->get('/custom-labels')
            ->assertOk()->assertSee('Custom Labels')->assertSee('100 × 150 mm')->assertSee('Baby Coil Parameters')
            ->assertSee('Grade')->assertSee('Thickness')->assertSee('Width')->assertSee('Value entered from app')
            ->assertDontSee('0.50 mm')->assertDontSee('0.70 mm')->assertDontSee('500 mm');
        $this->assertSame(1, substr_count($parameterPage->getContent(), 'data-attribute-name="Thickness"'));
        $this->assertSame(1, substr_count($parameterPage->getContent(), 'data-attribute-name="Width"'));

        $this->actingAs($admin)->post('/custom-labels', [
            'name' => 'Product Dispatch Label', 'label_size' => '100x150',
            'border_style' => 'dashed', 'border_width' => 2,
            'border_color' => '#172033', 'background_color' => '#ffffff',
            'elements' => $elements,
        ])->assertRedirect('/custom-labels');

        $label = CustomLabel::firstOrFail();
        $this->assertSame(100, $label->width_mm);
        $this->assertSame(150, $label->height_mm);
        $this->assertSame('Product: Baby Coil 250 mm', $label->elements[0]['text']);
        $this->assertSame('Aluminium Coil Scrap', $label->elements[1]['value']);
        $this->assertSame('Clean 1000 Series', $label->elements[2]['value']);

        $this->actingAs($admin)->get('/custom-labels/'.$label->id.'/print')
            ->assertOk()
            ->assertSee('Net Weight: 250.000 kg')
            ->assertSee('Thickness')
            ->assertDontSee('Thickness:')
            ->assertSee('font-size:14px', false)
            ->assertSee('font-weight:700', false)
            ->assertSee('size: 100mm 150mm', false);

        $this->actingAs($admin)->put('/custom-labels/'.$label->id, [
            'name' => 'Updated Dispatch Label', 'label_size' => '75x50',
            'border_style' => 'solid', 'border_width' => 1,
            'border_color' => '#0f8b8d', 'background_color' => '#f6ffff',
            'elements' => $elements,
        ])->assertRedirect('/custom-labels');

        $this->assertDatabaseHas('custom_labels', [
            'id' => $label->id, 'name' => 'Updated Dispatch Label',
            'width_mm' => 75, 'height_mm' => 50,
        ]);

        $this->actingAs($admin)->delete('/custom-labels/'.$label->id)
            ->assertRedirect();
        $this->assertDatabaseCount('custom_labels', 0);
    }

    public function test_staff_cannot_access_admin_label_designer(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $this->actingAs($staff)->get('/custom-labels')->assertForbidden();
        $this->actingAs($staff)->get('/')->assertOk()->assertDontSee('Custom Labels');
    }

    public function test_label_requires_supported_size_and_at_least_one_attribute(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post('/custom-labels', [
            'name' => 'Invalid Label', 'label_size' => '200x200',
            'border_style' => 'solid', 'border_width' => 1,
            'border_color' => '#172033', 'background_color' => '#ffffff',
            'elements' => '[]',
        ])->assertSessionHasErrors('label_size');

        $this->actingAs($admin)->post('/custom-labels', [
            'name' => 'Empty Label', 'label_size' => '75x75',
            'border_style' => 'solid', 'border_width' => 1,
            'border_color' => '#172033', 'background_color' => '#ffffff',
            'elements' => '[]',
        ])->assertSessionHasErrors('elements');
    }
}
