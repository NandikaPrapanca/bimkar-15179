<?php

namespace Tests\Feature;

use App\Models\DetailOrder;
use App\Models\Event;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTicketTest extends TestCase
{
    use RefreshDatabase;

    private function createEventWithTickets(int $stockA = 10, int $stockB = 5): array
    {
        $organizer = User::factory()->create();
        $kategori = Kategori::create(['nama' => 'Konser Musik']);

        $event = Event::create([
            'user_id' => $organizer->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Festival Musik Nusantara',
            'deskripsi' => 'Konser musik tahunan dengan berbagai musisi tanah air.',
            'tanggal_waktu' => now()->addDays(14),
            'lokasi' => 'Stadion Utama Jakarta',
            'gambar' => 'festival-musik.jpg',
        ]);

        $tiketReguler = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'reguler',
            'harga' => 150000,
            'stok' => $stockA,
        ]);

        $tiketVip = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'premium',
            'harga' => 350000,
            'stok' => $stockB,
        ]);

        return [$event, $tiketReguler, $tiketVip];
    }

    public function test_event_detail_renders_image_description_and_ticket_list(): void
    {
        [$event, $tiketReguler, $tiketVip] = $this->createEventWithTickets();

        $response = $this->get(route('events.show', $event));

        $response->assertStatus(200);
        $response->assertSee('<img', false);
        $response->assertSee('images/events/festival-musik.jpg', false);
        $response->assertSee($event->judul);
        $response->assertSee($event->deskripsi);
        $response->assertSee($tiketReguler->tipe);
        $response->assertSee('Rp 150.000');
        $response->assertSee($tiketVip->tipe);
        $response->assertSee('Rp 350.000');
    }

    public function test_authenticated_user_can_create_order_and_deduct_ticket_stock(): void
    {
        $buyer = User::factory()->create();
        [$event, $tiketReguler, $tiketVip] = $this->createEventWithTickets(10, 5);

        $response = $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $tiketReguler->id, 'jumlah' => 2],
                ['tiket_id' => $tiketVip->id, 'jumlah' => 1],
            ],
        ]);

        $expectedTotal = (2 * 150000) + (1 * 350000);

        $response->assertStatus(200)
            ->assertJson([
                'ok' => true,
            ]);

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertEquals($buyer->id, $order->user_id);
        $this->assertEquals($event->id, $order->event_id);
        $this->assertEquals($expectedTotal, (float) $order->total_harga);

        $this->assertDatabaseHas('detail_orders', [
            'order_id' => $order->id,
            'tiket_id' => $tiketReguler->id,
            'jumlah' => 2,
            'subtotal_harga' => 300000,
        ]);

        $this->assertDatabaseHas('detail_orders', [
            'order_id' => $order->id,
            'tiket_id' => $tiketVip->id,
            'jumlah' => 1,
            'subtotal_harga' => 350000,
        ]);

        $this->assertEquals(8, $tiketReguler->fresh()->stok);
        $this->assertEquals(4, $tiketVip->fresh()->stok);
    }

    public function test_order_history_displays_created_order_with_event_title_and_total_price(): void
    {
        $buyer = User::factory()->create();
        [$event, $tiketReguler] = $this->createEventWithTickets(10, 5);

        $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $tiketReguler->id, 'jumlah' => 3],
            ],
        ])->assertStatus(200);

        $response = $this->actingAs($buyer)->get(route('orders.index'));

        $response->assertStatus(200);
        $response->assertSee($event->judul);
        $response->assertSee('Rp 450.000');
    }

    public function test_order_detail_displays_ticket_type_quantity_subtotal_and_total_price(): void
    {
        $buyer = User::factory()->create();
        [$event, $tiketReguler, $tiketVip] = $this->createEventWithTickets(10, 5);

        $createResponse = $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $tiketReguler->id, 'jumlah' => 2],
                ['tiket_id' => $tiketVip->id, 'jumlah' => 1],
            ],
        ])->assertStatus(200);

        $orderId = $createResponse->json('order_id');

        $response = $this->actingAs($buyer)->get(route('orders.show', $orderId));

        $response->assertStatus(200);
        $response->assertSee('reguler');
        $response->assertSee('Qty: 2');
        $response->assertSee('Rp 300.000');
        $response->assertSee('premium');
        $response->assertSee('Qty: 1');
        $response->assertSee('Rp 350.000');
        $response->assertSee('Rp 650.000');
    }

    public function test_order_fails_with_422_when_requested_quantity_exceeds_available_stock(): void
    {
        $buyer = User::factory()->create();
        [$event, $tiketReguler] = $this->createEventWithTickets(3, 5);

        // Purchase all remaining stock until it reaches 0
        $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $tiketReguler->id, 'jumlah' => 3],
            ],
        ])->assertStatus(200)
          ->assertJson(['ok' => true]);

        $this->assertEquals(0, $tiketReguler->fresh()->stok);
        $ordersBefore = Order::count();
        $detailOrdersBefore = DetailOrder::count();

        // Attempt another purchase exceeding available stock (0)
        $failedResponse = $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $tiketReguler->id, 'jumlah' => 1],
            ],
        ]);

        $failedResponse->assertStatus(422)
            ->assertJson([
                'ok' => false,
            ]);

        $this->assertStringContainsString('Stok tidak cukup', $failedResponse->json('message'));
        $this->assertEquals($ordersBefore, Order::count());
        $this->assertEquals($detailOrdersBefore, DetailOrder::count());
        $this->assertGreaterThanOrEqual(0, $tiketReguler->fresh()->stok);
    }

    public function test_order_fails_with_422_when_ticket_belongs_to_different_event(): void
    {
        $buyer = User::factory()->create();
        [$eventA] = $this->createEventWithTickets(10, 5);

        $otherEvent = Event::create([
            'user_id' => $eventA->user_id,
            'kategori_id' => $eventA->kategori_id,
            'judul' => 'Event Lain',
            'deskripsi' => 'Deskripsi event lain.',
            'tanggal_waktu' => now()->addDays(20),
            'lokasi' => 'Bandung',
            'gambar' => 'lain.jpg',
        ]);

        $otherTicket = Tiket::create([
            'event_id' => $otherEvent->id,
            'tipe' => 'reguler',
            'harga' => 100000,
            'stok' => 10,
        ]);

        $response = $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $eventA->id,
            'items' => [
                ['tiket_id' => $otherTicket->id, 'jumlah' => 2],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'ok' => false,
            ]);

        $this->assertEquals(0, Order::count());
        $this->assertEquals(0, DetailOrder::count());
        $this->assertEquals(10, $otherTicket->fresh()->stok);
    }
}
