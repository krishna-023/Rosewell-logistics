<?php

namespace Tests\Feature;

use App\Models\DispatchLoad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DispatchPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatch_portal_requires_login(): void
    {
        $this->get(route('dispatch.index'))->assertRedirect(route('dispatch.login'));
    }

    public function test_authenticated_user_can_add_and_edit_a_load(): void
    {
        $user = User::create(['name' => 'Test Dispatcher', 'email' => 'dispatch@example.com', 'password' => 'test-password']);
        $this->actingAs($user);

        $this->post(route('dispatch.loads.store'), [
            'work_day' => '2026-12-17', 'sequence' => '1', 'driver' => 'RAVI',
            'company' => 'Test Broker', 'load_number' => 'RW-100', 'status' => 'AT PKUP',
            'pickup' => 'Mississauga, ON', 'delivery' => 'Brampton, ON', 'amount' => '450.00',
        ])->assertRedirect(route('dispatch.index'));

        $load = DispatchLoad::where('load_number', 'RW-100')->firstOrFail();
        $this->assertSame('RAVI', $load->driver);

        $this->put(route('dispatch.loads.update', $load), [
            'work_day' => '2026-12-17', 'sequence' => '1', 'driver' => 'RAVI',
            'company' => 'Test Broker', 'load_number' => 'RW-100', 'status' => 'DELIVERED',
            'pickup' => 'Mississauga, ON', 'delivery' => 'Brampton, ON', 'amount' => '450.00',
        ])->assertRedirect(route('dispatch.index'));

        $this->assertDatabaseHas('dispatch_loads', ['id' => $load->id, 'status' => 'DELIVERED']);
    }
}
