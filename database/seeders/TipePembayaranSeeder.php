<?php

namespace Database\Seeders;

use App\Models\TipePembayaran;
use Illuminate\Database\Seeder;

class TipePembayaranSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'Transfer Bank',
            'E-Wallet',
            'Cash',
        ];

        foreach ($types as $nama) {
            TipePembayaran::firstOrCreate(['nama' => $nama]);
        }
    }
}
