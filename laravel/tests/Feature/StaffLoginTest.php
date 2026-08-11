<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_staff_member_who_can_login_to_web_and_api(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/masters/staff', [
            'name' => 'API Staff User',
            'phone' => '+91 90000 00001',
            'email' => 'staff.login@example.com',
            'designation' => 'Inventory Operator',
            'employee_code' => 'STAFF-LOGIN-1',
            'password' => 'StrongPass123!',
            'is_active' => '1',
        ])->assertRedirect('/masters/staff');

        $staff = Staff::firstOrFail();
        $account = User::where('staff_id', $staff->id)->firstOrFail();
        $this->assertSame('staff', $account->role);

        auth()->logout();
        $this->post('/login', ['email' => 'staff.login@example.com', 'password' => 'StrongPass123!'])
            ->assertRedirect(route('dashboard'));
        $this->get('/')->assertOk()->assertSee('Stock overview');

        auth()->logout();
        $this->postJson('/api/v1/login', ['email' => 'staff.login@example.com', 'password' => 'StrongPass123!'])
            ->assertOk()->assertJsonPath('user.role', 'staff');
    }

    public function test_inactive_staff_member_cannot_login(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/masters/staff', [
            'name' => 'Inactive Staff', 'phone' => '9000000002', 'email' => 'inactive@example.com',
            'designation' => 'Operator', 'password' => 'StrongPass123!',
        ])->assertRedirect('/masters/staff');

        $staff = Staff::firstOrFail();
        $this->actingAs($admin)->put('/masters/staff/'.$staff->id, [
            'name' => $staff->name, 'phone' => $staff->phone, 'email' => $staff->email,
            'designation' => $staff->designation, 'employee_code' => $staff->employee_code, 'password' => '',
        ])->assertRedirect('/masters/staff');

        auth()->logout();
        $this->post('/login', ['email' => 'inactive@example.com', 'password' => 'StrongPass123!'])
            ->assertSessionHasErrors('email');
        $this->postJson('/api/v1/login', ['email' => 'inactive@example.com', 'password' => 'StrongPass123!'])
            ->assertUnauthorized();
    }
}
