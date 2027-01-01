<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\ExerciseMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function index()
    {
        $equipments = Equipment::where('is_hidden', false)->orderBy('category')->orderBy('name')->get()->groupBy('category');
        $hiddenEquipments = Equipment::where('is_hidden', true)->orderBy('name')->get();

        // Bagian Media Gerakan: semua nama gerakan yang dikenal (dari program aktif
        // + baris exercise_media), masing-masing dipasangkan medianya bila sudah ada.
        $mediaByKey = ExerciseMedia::all()->keyBy('name_key');
        // Daftar Gerakan hanya menampilkan gerakan yang sudah punya gambar,
        // supaya tidak numpuk nama ganda/varian program tanpa contoh visual.
        $exerciseRows = collect(ExerciseMedia::knownNames())
            ->map(fn ($name) => ['name' => $name, 'media' => $mediaByKey->get(ExerciseMedia::keyFor($name))])
            ->filter(fn ($row) => $row['media'] && $row['media']->media_path)
            ->values()
            ->all();

        return view('equipments', [
            'grouped' => $equipments,
            'hiddenEquipments' => $hiddenEquipments,
            'categories' => Equipment::CATEGORIES,
            'exerciseRows' => $exerciseRows,
        ]);
    }

    /** Aturan validasi foto alat (dipakai tambah alat & ganti foto). */
    private function imageRules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];
    }

    private function imageMessages(): array
    {
        return [
            'image.image' => 'File foto harus berupa gambar ya.',
            'image.mimes' => 'Format foto harus JPG, PNG, atau WebP ya.',
            'image.max' => 'Ukuran foto maksimal 4 MB ya.',
            'image.uploaded' => 'Foto gagal diunggah, coba lagi ya. Cek juga ukuran fotonya.',
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(Equipment::CATEGORIES)],
            'image' => $this->imageRules(),
        ], [
            'name.required' => 'Nama alat wajib diisi ya.',
            'category.required' => 'Pilih kategori alatnya dulu ya.',
            'category.in' => 'Kategori tidak valid.',
        ] + $this->imageMessages());

        $path = $request->hasFile('image')
            ? $request->file('image')->store('equipments', 'public')
            : null;

        Equipment::create([
            'name' => $data['name'],
            'category' => $data['category'],
            'is_available' => true,
            'image_path' => $path,
        ]);
        Equipment::makeThumb($path);
        return back()->with('success', 'Alat berhasil ditambahkan ✨');
    }

    /** Tambah/ganti foto alat yang sudah ada. */
    public function updatePhoto(Request $request, Equipment $equipment)
    {
        $request->validate([
            'image' => ['required', ...array_slice($this->imageRules(), 1)],
        ], $this->imageMessages());

        if ($equipment->image_path) {
            Storage::disk('public')->delete($equipment->image_path);
            Equipment::deleteThumb($equipment->image_path);
        }
        $equipment->update(['image_path' => $request->file('image')->store('equipments', 'public')]);
        Equipment::makeThumb($equipment->image_path);
        return back()->with('success', 'Foto ' . $equipment->name . ' berhasil disimpan 📸');
    }

    /** Hapus foto alat (alatnya tetap ada). */
    public function destroyPhoto(Equipment $equipment)
    {
        if ($equipment->image_path) {
            Storage::disk('public')->delete($equipment->image_path);
            Equipment::deleteThumb($equipment->image_path);
            $equipment->update(['image_path' => null]);
        }
        return back()->with('success', 'Foto ' . $equipment->name . ' sudah dihapus.');
    }

    public function toggle(Request $request, Equipment $equipment)
    {
        $equipment->update(['is_available' => ! $equipment->is_available]);

        // AJAX (dari halaman Alat Gym): balas JSON agar halaman tidak reload
        // dan posisi scroll tetap di tempat.
        if ($request->expectsJson()) {
            return response()->json([
                'is_available' => $equipment->is_available,
                'message' => $equipment->is_available
                    ? $equipment->name . ' sekarang tersedia ✨'
                    : $equipment->name . ' dinonaktifkan sementara.',
            ]);
        }

        return back();
    }

    /** Matikan/hidupkan alat: yang dimatikan tidak tampil di daftar utama dan tidak dipakai program. */
    public function toggleHidden(Equipment $equipment)
    {
        $equipment->update(['is_hidden' => ! $equipment->is_hidden]);

        return back()->with('success', $equipment->is_hidden
            ? $equipment->name . ' dimatikan, tidak tampil di daftar dan tidak dipakai program.'
            : $equipment->name . ' ditampilkan lagi di daftar alat ✨');
    }

    public function destroy(Equipment $equipment)
    {
        if ($equipment->image_path) {
            Storage::disk('public')->delete($equipment->image_path);
            Equipment::deleteThumb($equipment->image_path);
        }
        $equipment->delete();
        return back()->with('success', 'Alat sudah dihapus.');
    }

    public function reset()
    {
        Storage::disk('public')->deleteDirectory('equipments');
        Equipment::query()->delete();
        return back()->with('success', 'Semua alat sudah dihapus. Daftarnya kosong lagi, silakan input ulang dari awal ya 🌸');
    }
}
