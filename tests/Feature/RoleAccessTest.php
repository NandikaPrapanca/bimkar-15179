<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleEvent(): array
    {
        $organizer = User::factory()->create(['role' => 'admin']);
        $kategori = Kategori::create(['nama' => 'Musik']);
        $event = Event::create([
            'user_id' => $organizer->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Konser Uji Akses',
            'deskripsi' => 'Deskripsi konser uji akses.',
            'tanggal_waktu' => now()->addDays(5),
            'lokasi' => 'Jakarta',
            'gambar' => 'uji.jpg',
        ]);
        $tiket = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'reguler',
            'harga' => 100000,
            'stok' => 10,
        ]);

        return [$event, $tiket, $kategori];
    }

    public function test_guest_can_access_home_and_event_detail_with_login_prompts(): void
    {
        [$event] = $this->createSampleEvent();

        $homeResponse = $this->get(route('home'));
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('Login');
        $homeResponse->assertSee('Register');

        $eventResponse = $this->get(route('events.show', $event));
        $eventResponse->assertStatus(200);
        $eventResponse->assertSee('Login untuk Checkout');
    }

    public function test_guest_is_redirected_to_login_or_gets_401_on_protected_routes(): void
    {
        [$event, $tiket] = $this->createSampleEvent();
        $buyer = User::factory()->create(['role' => 'user']);
        $order = Order::create([
            'user_id' => $buyer->id,
            'event_id' => $event->id,
            'order_date' => now(),
            'total_harga' => 100000,
        ]);

        $protectedGetRoutes = [
            '/admin',
            '/admin/categories',
            '/admin/events',
            '/admin/tickets',
            '/admin/histories',
            '/orders',
            '/orders/' . $order->id,
        ];

        foreach ($protectedGetRoutes as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->post('/orders', [
            'event_id' => $event->id,
            'items' => [['tiket_id' => $tiket->id, 'jumlah' => 1]],
        ])->assertRedirect('/login');

        $this->postJson('/orders', [
            'event_id' => $event->id,
            'items' => [['tiket_id' => $tiket->id, 'jumlah' => 1]],
        ])->assertStatus(401);
    }

    public function test_regular_user_is_logged_out_and_redirected_when_hitting_admin_endpoints(): void
    {
        [$event] = $this->createSampleEvent();

        $adminEndpoints = [
            ['GET', '/admin', []],
            ['GET', '/admin/categories', []],
            ['POST', '/admin/categories', ['nama' => 'Baru']],
            ['GET', '/admin/events', []],
            ['POST', '/admin/tickets', ['event_id' => $event->id, 'tipe' => 'reguler', 'harga' => 50000, 'stok' => 5]],
            ['GET', '/admin/histories', []],
        ];

        foreach ($adminEndpoints as [$method, $url, $payload]) {
            $user = User::factory()->create(['role' => 'user']);

            $response = $this->actingAs($user)->call($method, $url, $payload);

            $response->assertRedirect('/login');
            $this->assertGuest();

            // Verify the user's session can no longer access auth-only routes
            $this->get('/orders')->assertRedirect('/login');
        }
    }

    public function test_admin_can_access_admin_routes_and_logout_clears_session(): void
    {
        $this->createSampleEvent();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/categories')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/events')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/histories')->assertStatus(200);

        $logoutResponse = $this->actingAs($admin)->post('/logout');
        $logoutResponse->assertRedirect('/');
        $this->assertGuest();

        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_user_a_can_currently_view_user_b_order_due_to_missing_ownership_check(): void
    {
        [$event] = $this->createSampleEvent();
        $userA = User::factory()->create(['role' => 'user']);
        $userB = User::factory()->create(['role' => 'user']);

        $orderB = Order::create([
            'user_id' => $userB->id,
            'event_id' => $event->id,
            'order_date' => now(),
            'total_harga' => 250000,
        ]);

        // Current OrderController@show does not enforce ownership ($order->user_id === Auth::id())
        $this->actingAs($userA)
            ->get(route('orders.show', $orderB))
            ->assertStatus(200);
    }
}
