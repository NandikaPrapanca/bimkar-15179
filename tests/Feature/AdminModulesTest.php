<?php

namespace Tests\Feature;

use App\Models\DetailOrder;
use App\Models\Event;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminModulesTest extends TestCase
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

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_module_6_dashboard_renders_accurate_counts(): void
    {
        $admin = $this->createAdmin();
        $buyer = User::factory()->create(['role' => 'user']);

        $cat1 = Kategori::create(['nama' => 'Musik']);
        $cat2 = Kategori::create(['nama' => 'Seminar']);

        $event1 = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $cat1->id,
            'judul' => 'Event Satu',
            'deskripsi' => 'Deskripsi 1',
            'tanggal_waktu' => now()->addDays(3),
            'lokasi' => 'Jakarta',
            'gambar' => 'e1.jpg',
        ]);
        $event2 = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $cat2->id,
            'judul' => 'Event Dua',
            'deskripsi' => 'Deskripsi 2',
            'tanggal_waktu' => now()->addDays(6),
            'lokasi' => 'Bandung',
            'gambar' => 'e2.jpg',
        ]);
        $event3 = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $cat1->id,
            'judul' => 'Event Tiga',
            'deskripsi' => 'Deskripsi 3',
            'tanggal_waktu' => now()->addDays(9),
            'lokasi' => 'Surabaya',
            'gambar' => 'e3.jpg',
        ]);

        Order::create([
            'user_id' => $buyer->id,
            'event_id' => $event1->id,
            'order_date' => now(),
            'total_harga' => 100000,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertViewHas('totalEvents', 3);
        $response->assertViewHas('totalCategories', 2);
        $response->assertViewHas('totalOrders', 1);
        $response->assertSee('>3<', false);
        $response->assertSee('>2<', false);
        $response->assertSee('>1<', false);
    }

    public function test_module_8_categories_crud_and_validation(): void
    {
        $admin = $this->createAdmin();

        // Index
        $this->actingAs($admin)->get(route('admin.categories.index'))->assertStatus(200);

        // Store valid
        $this->actingAs($admin)
            ->post(route('admin.categories.store'), ['nama' => 'Teater'])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Kategori berhasil ditambahkan.');

        $this->assertDatabaseHas('kategoris', ['nama' => 'Teater']);
        $category = Kategori::where('nama', 'Teater')->firstOrFail();

        // Validation: empty & duplicate
        $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->post(route('admin.categories.store'), ['nama' => ''])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasErrors('nama');

        $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->post(route('admin.categories.store'), ['nama' => 'Teater'])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasErrors('nama');

        // Update
        $this->actingAs($admin)
            ->put(route('admin.categories.update', $category->id), ['nama' => 'Seni Pertunjukan'])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Kategori berhasil diperbarui.');

        $this->assertDatabaseHas('kategoris', ['id' => $category->id, 'nama' => 'Seni Pertunjukan']);

        // Destroy
        $this->actingAs($admin)
            ->delete(route('admin.categories.destroy', $category->id))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Kategori berhasil dihapus.');

        $this->assertDatabaseMissing('kategoris', ['id' => $category->id]);
    }

    public function test_module_9_events_crud_with_image_upload_and_validation(): void
    {
        $admin = $this->createAdmin();
        $kategori = Kategori::create(['nama' => 'Festival']);

        // Validation: empty required fields
        $this->actingAs($admin)
            ->post(route('admin.events.store'), [])
            ->assertSessionHasErrors(['judul', 'deskripsi', 'tanggal_waktu', 'lokasi', 'kategori_id', 'gambar']);

        // Validation: non-image file
        $nonImage = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('admin.events.store'), [
                'judul' => 'Event Invalid File',
                'deskripsi' => 'Deskripsi',
                'tanggal_waktu' => now()->addDays(5)->format('Y-m-d\TH:i'),
                'lokasi' => 'Jakarta',
                'kategori_id' => $kategori->id,
                'gambar' => $nonImage,
            ])
            ->assertSessionHasErrors('gambar');

        // Validation: oversized image (> 2048 KB)
        $oversizedImage = UploadedFile::fake()->image('huge.jpg')->size(3000);
        $this->actingAs($admin)
            ->post(route('admin.events.store'), [
                'judul' => 'Event Oversized',
                'deskripsi' => 'Deskripsi',
                'tanggal_waktu' => now()->addDays(5)->format('Y-m-d\TH:i'),
                'lokasi' => 'Jakarta',
                'kategori_id' => $kategori->id,
                'gambar' => $oversizedImage,
            ])
            ->assertSessionHasErrors('gambar');

        // Store valid event with fake image
        $validImage = UploadedFile::fake()->image('poster.jpg', 600, 400);
        $this->actingAs($admin)
            ->post(route('admin.events.store'), [
                'judul' => 'Festival Cahaya',
                'deskripsi' => 'Deskripsi Festival Cahaya',
                'tanggal_waktu' => now()->addDays(10)->format('Y-m-d\TH:i'),
                'lokasi' => 'Bandung',
                'kategori_id' => $kategori->id,
                'gambar' => $validImage,
            ])
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success', 'Event berhasil ditambahkan.');

        $event = Event::where('judul', 'Festival Cahaya')->firstOrFail();
        $this->assertEquals($admin->id, $event->user_id);
        $this->assertNotEmpty($event->gambar);
        $this->createdImages[] = $event->gambar;
        $this->assertFileExists(public_path('images/events/' . $event->gambar));

        $originalImage = $event->gambar;

        // Update without replacing image
        $this->actingAs($admin)
            ->put(route('admin.events.update', $event->id), [
                'judul' => 'Festival Cahaya Updated',
                'deskripsi' => 'Deskripsi Baru',
                'tanggal_waktu' => now()->addDays(12)->format('Y-m-d\TH:i'),
                'lokasi' => 'Yogyakarta',
                'kategori_id' => $kategori->id,
            ])
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success', 'Event berhasil diperbarui.');

        $event->refresh();
        $this->assertEquals('Festival Cahaya Updated', $event->judul);
        $this->assertEquals($originalImage, $event->gambar);

        // Validation: invalid update input returns field validation errors
        $this->actingAs($admin)
            ->put(route('admin.events.update', $event->id), [
                'judul' => '',
                'deskripsi' => 'Deskripsi Baru',
                'tanggal_waktu' => now()->addDays(12)->format('Y-m-d\TH:i'),
                'lokasi' => 'Yogyakarta',
                'kategori_id' => $kategori->id,
            ])
            ->assertSessionHasErrors('judul');

        // Update with replacing image
        $newImage = UploadedFile::fake()->image('poster-new.png', 600, 400);
        $this->actingAs($admin)
            ->put(route('admin.events.update', $event->id), [
                'judul' => 'Festival Cahaya Final',
                'deskripsi' => 'Deskripsi Final',
                'tanggal_waktu' => now()->addDays(12)->format('Y-m-d\TH:i'),
                'lokasi' => 'Surabaya',
                'kategori_id' => $kategori->id,
                'gambar' => $newImage,
            ])
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success', 'Event berhasil diperbarui.');

        $event->refresh();
        $replacedImage = $event->gambar;
        $this->createdImages[] = $replacedImage;
        $this->assertFileExists(public_path('images/events/' . $replacedImage));
        $this->assertFileDoesNotExist(public_path('images/events/' . $originalImage));

        // Destroy deletes uploaded image file
        $this->actingAs($admin)
            ->delete(route('admin.events.destroy', $event->id))
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success', 'Event berhasil dihapus.');

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertFileDoesNotExist(public_path('images/events/' . $replacedImage));

        // Destroy event with seeded/missing image path does not crash
        $seededEvent = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Event Seeded',
            'deskripsi' => 'Deskripsi',
            'tanggal_waktu' => now()->addDays(5),
            'lokasi' => 'Jakarta',
            'gambar' => 'events/konser_rock.jpg',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.events.destroy', $seededEvent->id))
            ->assertRedirect(route('admin.events.index'));
        $this->assertDatabaseMissing('events', ['id' => $seededEvent->id]);
    }

    public function test_module_10_tickets_crud_and_validation(): void
    {
        $admin = $this->createAdmin();
        $kategori = Kategori::create(['nama' => 'Workshop']);
        $event = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Laravel Workshop',
            'deskripsi' => 'Belajar Laravel',
            'tanggal_waktu' => now()->addDays(7),
            'lokasi' => 'Semarang',
            'gambar' => 'workshop.jpg',
        ]);

        // Validation: nonexistent event_id and negative harga/stok
        $this->actingAs($admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => 99999,
                'tipe' => 'reguler',
                'harga' => -100,
                'stok' => -5,
            ])
            ->assertSessionHasErrors(['event_id', 'harga', 'stok']);

        // Validation: invalid tipe fails cleanly
        $this->actingAs($admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => $event->id,
                'tipe' => 'vip',
                'harga' => 75000,
                'stok' => 10,
            ])
            ->assertStatus(302)
            ->assertSessionHasErrors('tipe');

        // Store valid ticket
        $this->actingAs($admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => $event->id,
                'tipe' => 'reguler',
                'harga' => 75000,
                'stok' => 50,
            ])
            ->assertRedirect(route('admin.events.show', $event->id))
            ->assertSessionHas('success', 'Ticket berhasil ditambahkan.');

        $ticket = Tiket::where('event_id', $event->id)->firstOrFail();

        // Validation: invalid tipe on update
        $this->actingAs($admin)
            ->put(route('admin.tickets.update', $ticket->id), [
                'tipe' => 'vvip',
                'harga' => 150000,
                'stok' => 25,
            ])
            ->assertStatus(302)
            ->assertSessionHasErrors('tipe');

        // Update ticket
        $this->actingAs($admin)
            ->put(route('admin.tickets.update', $ticket->id), [
                'tipe' => 'premium',
                'harga' => 150000,
                'stok' => 25,
            ])
            ->assertRedirect(route('admin.events.show', $event->id))
            ->assertSessionHas('success', 'Ticket berhasil diperbarui.');

        $this->assertDatabaseHas('tikets', [
            'id' => $ticket->id,
            'tipe' => 'premium',
            'harga' => 150000,
            'stok' => 25,
        ]);

        // Destroy ticket
        $this->actingAs($admin)
            ->delete(route('admin.tickets.destroy', $ticket->id))
            ->assertRedirect(route('admin.events.show', $event->id))
            ->assertSessionHas('success', 'Ticket berhasil dihapus.');

        $this->assertDatabaseMissing('tikets', ['id' => $ticket->id]);
    }

    public function test_module_11_admin_histories_lists_all_orders_and_shows_detail(): void
    {
        $admin = $this->createAdmin();
        $buyer1 = User::factory()->create(['name' => 'Budi Santoso', 'role' => 'user']);
        $buyer2 = User::factory()->create(['name' => 'Siti Aminah', 'role' => 'user']);

        $kategori = Kategori::create(['nama' => 'Konser']);
        $event = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Konser Akbar',
            'deskripsi' => 'Konser musik akbar.',
            'tanggal_waktu' => now()->addDays(15),
            'lokasi' => 'GBK',
            'gambar' => 'akbar.jpg',
        ]);

        $tiketReg = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'reguler',
            'harga' => 100000,
            'stok' => 20,
        ]);
        $tiketPrem = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'premium',
            'harga' => 250000,
            'stok' => 10,
        ]);

        $order1 = Order::create([
            'user_id' => $buyer1->id,
            'event_id' => $event->id,
            'order_date' => now(),
            'total_harga' => 450000,
        ]);
        DetailOrder::create([
            'order_id' => $order1->id,
            'tiket_id' => $tiketReg->id,
            'jumlah' => 2,
            'subtotal_harga' => 200000,
        ]);
        DetailOrder::create([
            'order_id' => $order1->id,
            'tiket_id' => $tiketPrem->id,
            'jumlah' => 1,
            'subtotal_harga' => 250000,
        ]);

        $order2 = Order::create([
            'user_id' => $buyer2->id,
            'event_id' => $event->id,
            'order_date' => now(),
            'total_harga' => 100000,
        ]);
        DetailOrder::create([
            'order_id' => $order2->id,
            'tiket_id' => $tiketReg->id,
            'jumlah' => 1,
            'subtotal_harga' => 100000,
        ]);

        // Index across users
        $indexResponse = $this->actingAs($admin)->get(route('admin.histories.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Budi Santoso');
        $indexResponse->assertSee('Siti Aminah');
        $indexResponse->assertSee('Konser Akbar');
        $indexResponse->assertSee($order1->created_at->format('d M Y'));
        $indexResponse->assertSee('450.000');
        $indexResponse->assertSee('100.000');

        // Show detail
        $showResponse = $this->actingAs($admin)->get(route('admin.histories.show', $order1->id));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('reguler');
        $showResponse->assertSee('Qty: 2');
        $showResponse->assertSee('Rp 200.000');
        $showResponse->assertSee('premium');
        $showResponse->assertSee('Qty: 1');
        $showResponse->assertSee('Rp 250.000');
        $showResponse->assertSee('Rp 450.000');
    }
}
