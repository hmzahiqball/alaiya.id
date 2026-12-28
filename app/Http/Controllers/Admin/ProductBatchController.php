<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductBatchController extends Controller
{
    private const DEFAULT_IMAGE = 'https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=900&q=80';

    public function index(Request $request): View
    {
        $products = Product::query()
            ->with(['variants', 'batches'])
            ->orderByDesc('id')
            ->get();

        $editingProduct = $request->filled('edit')
            ? Product::with('variants')->find($request->integer('edit'))
            : null;

        $editingBatch = $request->filled('edit_batch')
            ? PoBatch::with('product')->find($request->integer('edit_batch'))
            : null;

        return view('admin.products', compact('products', 'editingProduct', 'editingBatch'));
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'not_regex:/batik/i'],
            'category' => ['required', 'string', 'max:80', 'not_regex:/batik/i'],
            'price' => ['required', 'integer', 'min:1000'],
            'material' => ['required', 'string', 'max:150'],
            'dimensions' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'image_file' => ['nullable', 'image', 'max:2048'],
            'colors' => ['required', 'string', 'max:300'],
            'publish_action' => ['nullable', 'in:draft,publish'],
        ], [
            'name.not_regex' => 'Produk alaiya.id khusus fashion harian tanpa unsur batik.',
            'category.not_regex' => 'Kategori produk alaiya.id wajib non-batik.',
        ]);

        $colorNames = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['colors'])))));
        if (empty($colorNames)) {
            return back()
                ->withErrors(['colors' => 'Minimal satu varian warna wajib diisi.'])
                ->withInput();
        }

        $imageUrl = $data['image_url'] ?? self::DEFAULT_IMAGE;
        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('products', 'public');
            $imageUrl = '/storage/' . $path;
        }

        $isActive = ($data['publish_action'] ?? 'publish') !== 'draft';

        $product = Product::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']) . '-' . Str::lower(Str::random(4)),
            'category' => $data['category'],
            'price' => $data['price'],
            'material' => $data['material'],
            'dimensions' => $data['dimensions'],
            'description' => $data['description'] ?? null,
            'image_url' => $imageUrl,
            'is_active' => $isActive,
        ]);

        foreach ($colorNames as $color) {
            ProductVariant::create([
                'product_id' => $product->id,
                'color_name' => $color,
                'color_hex' => $this->guessColorHex($color),
                'is_active' => true,
            ]);
        }

        $statusInfo = $isActive ? 'diterbitkan ke katalog' : 'disimpan sebagai draf';

        return redirect()->route('admin.products.index')
            ->with('success', "Master produk '{$product->name}' berhasil {$statusInfo}.");
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'not_regex:/batik/i'],
            'category' => ['required', 'string', 'max:80', 'not_regex:/batik/i'],
            'price' => ['required', 'integer', 'min:1000'],
            'material' => ['required', 'string', 'max:150'],
            'dimensions' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/storage\/)/i'],
            'image_file' => ['nullable', 'image', 'max:2048'],
            'publish_action' => ['nullable', 'in:draft,publish'],
        ], [
            'name.not_regex' => 'Produk alaiya.id khusus fashion harian tanpa unsur batik.',
            'category.not_regex' => 'Kategori produk alaiya.id wajib non-batik.',
            'image_url.regex' => 'URL gambar harus diawali http://, https://, atau path /storage/.',
        ]);

        $imageUrl = !empty($data['image_url']) ? $data['image_url'] : $product->image_url;
        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('products', 'public');
            $imageUrl = '/storage/' . $path;
        }

        $isActive = isset($data['publish_action'])
            ? $data['publish_action'] !== 'draft'
            : $product->is_active;

        $product->update([
            'name' => $data['name'],
            'category' => $data['category'],
            'price' => $data['price'],
            'material' => $data['material'],
            'dimensions' => $data['dimensions'],
            'description' => $data['description'] ?? null,
            'image_url' => $imageUrl,
            'is_active' => $isActive,
        ]);

        return redirect()->route('admin.products.index')
            ->with('success', "Master produk '{$product->name}' berhasil diperbarui.");
    }

    public function toggleProduct(Product $product): RedirectResponse
    {
        $product->update(['is_active' => !$product->is_active]);
        $statusText = $product->is_active ? 'diterbitkan ke katalog publik' : 'dinonaktifkan (disembunyikan dari katalog)';

        return back()->with('success', "Produk '{$product->name}' {$statusText}.");
    }

    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'color_name' => ['required', 'string', 'max:60'],
            'color_hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $cleanName = trim($data['color_name']);
        $exists = $product->variants()
            ->whereRaw('LOWER(color_name) = ?', [Str::lower($cleanName)])
            ->exists();

        if ($exists) {
            return back()->with('error', "Varian warna '{$cleanName}' sudah terdaftar pada produk {$product->name}.");
        }

        $product->variants()->create([
            'color_name' => $cleanName,
            'color_hex' => $data['color_hex'] ?: $this->guessColorHex($cleanName),
            'is_active' => true,
        ]);

        return back()->with('success', "Varian warna '{$cleanName}' ditambahkan ke {$product->name}.");
    }

    public function updateVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $data = $request->validate([
            'color_name' => ['required', 'string', 'max:60'],
            'color_hex' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $cleanName = trim($data['color_name']);
        $duplicate = ProductVariant::query()
            ->where('product_id', $variant->product_id)
            ->where('id', '!=', $variant->id)
            ->whereRaw('LOWER(color_name) = ?', [Str::lower($cleanName)])
            ->exists();

        if ($duplicate) {
            return back()->with('error', "Varian warna '{$cleanName}' sudah dipakai di produk yang sama.");
        }

        $variant->update([
            'color_name' => $cleanName,
            'color_hex' => $data['color_hex'],
        ]);

        return back()->with('success', "Varian warna '{$cleanName}' berhasil diperbarui.");
    }

    public function toggleVariant(ProductVariant $variant): RedirectResponse
    {
        $variant->update(['is_active' => !$variant->is_active]);
        $label = $variant->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Varian warna '{$variant->color_name}' berhasil {$label}.");
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'batch_code' => ['required', 'string', 'max:40', 'unique:po_batches,batch_code'],
            'title' => ['required', 'string', 'max:150'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'quota_total' => ['required', 'integer', 'min:1'],
            'production_estimate' => ['required', 'string', 'max:150'],
            'status' => ['nullable', 'in:open,scheduled'],
        ], [
            'batch_code.unique' => 'Kode Batch PO tersebut sudah digunakan. Gunakan kode unik baru.',
            'end_at.after' => 'Periode selesai batch harus setelah periode mulai.',
        ]);

        $status = $data['status'] ?? 'open';

        return DB::transaction(function () use ($data, $status) {
            // Kunci baris produk agar tidak terjadi race condition pembukaan 2 batch terbuka bersamaan
            Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();

            // BR-02 / AC-06: Maksimal 1 batch berstatus Terbuka (open) per produk pada waktu yang sama
            if ($status === 'open') {
                $hasOpen = PoBatch::where('product_id', $data['product_id'])
                    ->where('status', 'open')
                    ->exists();

                if ($hasOpen) {
                    return back()
                        ->with('error', 'Produk ini sudah memiliki batch PO yang berstatus Terbuka (BR-02 / AC-06). Tutup batch aktif terlebih dahulu atau buat sebagai Terjadwal.')
                        ->withInput();
                }
            }

            PoBatch::create([
                'product_id' => $data['product_id'],
                'batch_code' => Str::upper(trim($data['batch_code'])),
                'title' => $data['title'],
                'start_at' => $data['start_at'],
                'end_at' => $data['end_at'],
                'quota_total' => $data['quota_total'],
                'allocated_units' => 0,
                'status' => $status,
                'production_estimate' => $data['production_estimate'],
            ]);

            $statusLabel = $status === 'scheduled' ? 'dijadwalkan' : 'dibuka';

            return redirect()->route('admin.products.index')
                ->with('success', "Batch {$data['batch_code']} berhasil {$statusLabel} dengan kuota {$data['quota_total']} pcs.");
        });
    }

    public function updateBatch(Request $request, PoBatch $batch): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:150'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'quota_total' => ['required', 'integer', 'min:1'],
            'production_estimate' => ['nullable', 'string', 'max:150'],
            'status' => ['required', 'in:scheduled,open,closed'],
        ]);

        return DB::transaction(function () use ($data, $batch) {
            $lockedBatch = PoBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            // BR-03 / AC-06: Kuota tidak boleh diturunkan di bawah jumlah unit yang sudah teralokasi
            if ((int) $data['quota_total'] < $lockedBatch->allocated_units) {
                return back()->with('error', "Kuota tidak boleh diturunkan menjadi {$data['quota_total']} pcs karena sudah ada {$lockedBatch->allocated_units} pcs unit teralokasi (BR-03 / AC-06).");
            }

            $startAt = !empty($data['start_at']) ? Carbon::parse($data['start_at']) : $lockedBatch->start_at;
            $endAt = !empty($data['end_at']) ? Carbon::parse($data['end_at']) : $lockedBatch->end_at;

            if ($endAt->lte($startAt)) {
                return back()->with('error', 'Periode selesai batch harus setelah periode mulai.');
            }

            // BR-02 / AC-06: Cegah mengaktifkan batch kedua pada produk yang sudah punya batch Terbuka
            if ($data['status'] === 'open') {
                $otherOpen = PoBatch::where('product_id', $lockedBatch->product_id)
                    ->where('id', '!=', $lockedBatch->id)
                    ->where('status', 'open')
                    ->exists();

                if ($otherOpen) {
                    return back()->with('error', 'Sudah ada batch Terbuka lain untuk produk ini (BR-02 / AC-06).');
                }
            }

            $lockedBatch->update([
                'title' => !empty($data['title']) ? $data['title'] : $lockedBatch->title,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'quota_total' => (int) $data['quota_total'],
                'production_estimate' => !empty($data['production_estimate']) ? $data['production_estimate'] : $lockedBatch->production_estimate,
                'status' => $data['status'],
            ]);

            return redirect()->route('admin.products.index')
                ->with('success', "Pengaturan Batch {$lockedBatch->batch_code} berhasil diperbarui.");
        });
    }

    public function closeBatch(PoBatch $batch): RedirectResponse
    {
        return DB::transaction(function () use ($batch) {
            $lockedBatch = PoBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($lockedBatch->status === 'closed') {
                return back()->with('error', "Batch {$lockedBatch->batch_code} sudah berstatus Ditutup.");
            }

            $lockedBatch->update(['status' => 'closed']);

            return redirect()->route('admin.products.index')
                ->with('success', "Batch {$lockedBatch->batch_code} telah ditutup. Pesanan PO baru dihentikan.");
        });
    }

    private function guessColorHex(string $colorName): string
    {
        $lower = Str::lower($colorName);

        return match (true) {
            str_contains($lower, 'sage') => '#6F8F7E',
            str_contains($lower, 'rose'), str_contains($lower, 'pink'), str_contains($lower, 'dusty') => '#C48B8E',
            str_contains($lower, 'oat'), str_contains($lower, 'cream'), str_contains($lower, 'nude') => '#E0D5C4',
            str_contains($lower, 'charcoal'), str_contains($lower, 'abu'), str_contains($lower, 'grey') => '#36393F',
            str_contains($lower, 'navy'), str_contains($lower, 'biru') => '#253659',
            str_contains($lower, 'black'), str_contains($lower, 'hitam') => '#18181B',
            str_contains($lower, 'white'), str_contains($lower, 'putih') => '#F3F1EC',
            str_contains($lower, 'mocha'), str_contains($lower, 'coklat'), str_contains($lower, 'brown') => '#8C6D5A',
            str_contains($lower, 'olive') => '#7A8463',
            default => '#0F213D',
        };
    }
}