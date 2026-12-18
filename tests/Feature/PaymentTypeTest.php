<?php

namespace Tests\Feature;

use App\Models\TipePembayaran;
use App\Models\User;
use Database\Seeders\TipePembayaranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_accessing_payment_types(): void
    {
        $this->get('/admin/payment-types')->assertRedirect('/login');
        $this->post('/admin/payment-types', ['nama' => 'QRIS'])->assertRedirect('/login');
    }

    public function test_regular_user_is_logged_out_and_redirected_when_accessing_payment_types(): void
    {
        $userA = User::factory()->create(['role' => 'user']);
        $this->actingAs($userA)
            ->get('/admin/payment-types')
            ->assertRedirect('/login');
        $this->assertGuest();

        $userB = User::factory()->create(['role' => 'user']);
        $this->actingAs($userB)
            ->post('/admin/payment-types', ['nama' => 'QRIS'])
            ->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_can_crud_payment_types_including_saving_same_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // View list (empty initially)
        $this->actingAs($admin)
            ->get(route('admin.payment-types.index'))
            ->assertStatus(200)
            ->assertSee('Manajemen Tipe Pembayaran')
            ->assertSee('Tidak ada tipe pembayaran tersedia.');

        // Create
        $this->actingAs($admin)
            ->post(route('admin.payment-types.store'), ['nama' => 'Transfer Bank'])
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHas('success', 'Tipe pembayaran berhasil ditambahkan.');

        $this->assertDatabaseHas('tipe_pembayarans', ['nama' => 'Transfer Bank']);
        $paymentType = TipePembayaran::where('nama', 'Transfer Bank')->firstOrFail();

        // List displays created item
        $this->actingAs($admin)
            ->get(route('admin.payment-types.index'))
            ->assertStatus(200)
            ->assertSee('Transfer Bank');

        // Update with the exact same name (must not fail unique validation)
        $this->actingAs($admin)
            ->put(route('admin.payment-types.update', $paymentType->id), ['nama' => 'Transfer Bank'])
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHas('success', 'Tipe pembayaran berhasil diperbarui.');

        // Update with a new name
        $this->actingAs($admin)
            ->put(route('admin.payment-types.update', $paymentType->id), ['nama' => 'Virtual Account'])
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHas('success', 'Tipe pembayaran berhasil diperbarui.');

        $this->assertDatabaseHas('tipe_pembayarans', [
            'id' => $paymentType->id,
            'nama' => 'Virtual Account',
        ]);

        // Delete
        $this->actingAs($admin)
            ->delete(route('admin.payment-types.destroy', $paymentType->id))
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHas('success', 'Tipe pembayaran berhasil dihapus.');

        $this->assertDatabaseMissing('tipe_pembayarans', ['id' => $paymentType->id]);
    }

    public function test_validation_rejects_empty_and_duplicate_payment_type_names(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        TipePembayaran::create(['nama' => 'E-Wallet']);

        // Empty nama
        $this->actingAs($admin)
            ->from(route('admin.payment-types.index'))
            ->post(route('admin.payment-types.store'), ['nama' => ''])
            ->assertStatus(302)
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHasErrors('nama');

        // Duplicate nama
        $this->actingAs($admin)
            ->from(route('admin.payment-types.index'))
            ->post(route('admin.payment-types.store'), ['nama' => 'E-Wallet'])
            ->assertStatus(302)
            ->assertRedirect(route('admin.payment-types.index'))
            ->assertSessionHasErrors('nama');
    }

    public function test_tipe_pembayaran_seeder_is_idempotent(): void
    {
        $this->seed(TipePembayaranSeeder::class);
        $this->seed(TipePembayaranSeeder::class);

        $this->assertDatabaseCount('tipe_pembayarans', 3);
        $this->assertDatabaseHas('tipe_pembayarans', ['nama' => 'Transfer Bank']);
        $this->assertDatabaseHas('tipe_pembayarans', ['nama' => 'E-Wallet']);
        $this->assertDatabaseHas('tipe_pembayarans', ['nama' => 'Cash']);
    }
}
