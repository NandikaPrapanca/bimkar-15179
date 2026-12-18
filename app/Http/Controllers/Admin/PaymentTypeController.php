<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TipePembayaran;
use Illuminate\Http\Request;

class PaymentTypeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $paymentTypes = TipePembayaran::all();
        return view('admin.payment-type.index', compact('paymentTypes'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $payload = $request->validate([
            'nama' => 'required|string|max:255|unique:tipe_pembayarans,nama',
        ], [
            'nama.required' => 'Nama tipe pembayaran wajib diisi.',
            'nama.unique' => 'Nama tipe pembayaran sudah ada.',
        ]);

        TipePembayaran::create([
            'nama' => $payload['nama'],
        ]);

        return redirect()->route('admin.payment-types.index')
            ->with('success', 'Tipe pembayaran berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $payload = $request->validate([
            'nama' => 'required|string|max:255|unique:tipe_pembayarans,nama,' . $id,
        ], [
            'nama.required' => 'Nama tipe pembayaran wajib diisi.',
            'nama.unique' => 'Nama tipe pembayaran sudah ada.',
        ]);

        $paymentType = TipePembayaran::findOrFail($id);
        $paymentType->nama = $payload['nama'];
        $paymentType->save();

        return redirect()->route('admin.payment-types.index')
            ->with('success', 'Tipe pembayaran berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $paymentType = TipePembayaran::findOrFail($id);
        $paymentType->delete();

        return redirect()->route('admin.payment-types.index')
            ->with('success', 'Tipe pembayaran berhasil dihapus.');
    }
}
