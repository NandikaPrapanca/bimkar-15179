<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Kategori;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UserFlowAndIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $createdImages = [];

    protected function tearDown(): void
    {
        foreach ($this->createdImages as $filename) {
            $path = public_path('images/events/' . $filename);
            if ($filename && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->createdImages = [];

        parent::tearDown();
    }

    public function test_module_12_homepage_shows_categories_events_cheapest_price_and_fallback(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $catMusik = Kategori::create(['nama' => 'Musik']);
        $catSeni = Kategori::create(['nama' => 'Seni']);

        $eventWithTickets = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catMusik->id,
            'judul' => 'Konser Indie',
            'deskripsi' => 'Konser musik indie.',
            'tanggal_waktu' => now()->addDays(5),
            'lokasi' => 'Jakarta',
            'gambar' => 'indie.jpg',
        ]);
        Tiket::create([
            'event_id' => $eventWithTickets->id,
            'tipe' => 'reguler',
            'harga' => 100000,
            'stok' => 10,
        ]);
        Tiket::create([
            'event_id' => $eventWithTickets->id,
            'tipe' => 'premium',
            'harga' => 250000,
            'stok' => 5,
        ]);

        Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catSeni->id,
            'judul' => 'Pameran Lukisan',
            'deskripsi' => 'Pameran seni rupa.',
            'tanggal_waktu' => now()->addDays(8),
            'lokasi' => 'Bandung',
            'gambar' => 'lukisan.jpg',
        ]);

        $response = $this->get(route('home'));

        $response->assertStatus(200);
        $response->assertSee('Semua');
        $response->assertSee('Musik');
        $response->assertSee('Seni');
        $response->assertSee('Konser Indie');
        $response->assertSee('Rp 100.000');
        $response->assertSee('Pameran Lukisan');
        $response->assertSee('Harga tidak tersedia');
    }

    public function test_homepage_category_filtering_and_clearing_filter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $catMusik = Kategori::create(['nama' => 'Musik']);
        $catTech = Kategori::create(['nama' => 'Teknologi']);

        Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catMusik->id,
            'judul' => 'Jazz Night',
            'deskripsi' => 'Malam musik jazz.',
            'tanggal_waktu' => now()->addDays(4),
            'lokasi' => 'Jakarta',
            'gambar' => 'jazz.jpg',
        ]);

        Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catTech->id,
            'judul' => 'Tech Summit',
            'deskripsi' => 'Konferensi teknologi.',
            'tanggal_waktu' => now()->addDays(6),
            'lokasi' => 'Surabaya',
            'gambar' => 'tech.jpg',
        ]);

        // Filtered by Musik
        $filtered = $this->get(route('home', ['kategori' => $catMusik->id]));
        $filtered->assertStatus(200);
        $filtered->assertSee('Jazz Night');
        $filtered->assertDontSee('Tech Summit');

        // Cleared filter returns all events
        $all = $this->get(route('home'));
        $all->assertStatus(200);
        $all->assertSee('Jazz Night');
        $all->assertSee('Tech Summit');
    }

    public function test_cross_role_integration_admin_event_and_ticket_to_user_order_and_admin_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['name' => 'Rina Pembeli', 'role' => 'user']);
        $kategori = Kategori::create(['nama' => 'Olahraga']);

        // 1. Admin creates event with fake image
        $image = UploadedFile::fake()->image('marathon.jpg', 600, 400);
        $this->actingAs($admin)
            ->post(route('admin.events.store'), [
                'judul' => 'Jakarta Marathon',
                'deskripsi' => 'Lomba lari tahunan.',
                'tanggal_waktu' => now()->addDays(14)->format('Y-m-d\TH:i'),
                'lokasi' => 'Monas',
                'kategori_id' => $kategori->id,
                'gambar' => $image,
            ])
            ->assertRedirect(route('admin.events.index'));

        $event = Event::where('judul', 'Jakarta Marathon')->firstOrFail();
        $this->createdImages[] = $event->gambar;

        // 2. Admin adds two ticket tiers
        $this->actingAs($admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => $event->id,
                'tipe' => 'reguler',
                'harga' => 120000,
                'stok' => 10,
            ])
            ->assertRedirect(route('admin.events.show', $event->id));

        $this->actingAs($admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => $event->id,
                'tipe' => 'premium',
                'harga' => 300000,
                'stok' => 5,
            ])
            ->assertRedirect(route('admin.events.show', $event->id));

        $regulerTicket = Tiket::where('event_id', $event->id)->where('tipe', 'reguler')->firstOrFail();

        // 3. Homepage and Event Detail show the new event with the lowest price
        $home = $this->get(route('home'));
        $home->assertStatus(200);
        $home->assertSee('Jakarta Marathon');
        $home->assertSee('Rp 120.000');

        $detail = $this->get(route('events.show', $event));
        $detail->assertStatus(200);
        $detail->assertSee('Jakarta Marathon');
        $detail->assertSee('Rp 120.000');
        $detail->assertSee('Rp 300.000');

        // 4. Regular user places an order
        $this->actingAs($buyer)
            ->postJson(route('orders.store'), [
                'event_id' => $event->id,
                'items' => [
                    ['tiket_id' => $regulerTicket->id, 'jumlah' => 2],
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        // 5. Order appears in /admin/histories and increments transaction count on /admin
        $histories = $this->actingAs($admin)->get(route('admin.histories.index'));
        $histories->assertStatus(200);
        $histories->assertSee('Rina Pembeli');
        $histories->assertSee('Jakarta Marathon');
        $histories->assertSee('240.000');

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboard->assertStatus(200);
        $dashboard->assertViewHas('totalOrders', 1);
    }
}
