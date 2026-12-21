<?php

namespace App\Services\NgpAgent;

use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RagContextBuilderService
{
    public function __construct(
        protected CompanyKnowledgeBase $knowledgeBase,
        protected ?NgpAgentLearningMemory $learningMemory = null
    ) {}

    /**
     * Modul B: Kumpulkan konteks RAG riil dari tabel `services`, `service_pages`, `products` (bila ada),
     * profil resmi PT. Nazwa Graha Pratama, serta ringkasan Learning Memory terbaru untuk mencegah halusinasi.
     */
    public function buildContext(?string $category = null): array
    {
        $kb = $this->knowledgeBase->load();
        $memoryService = $this->learningMemory ?? app(NgpAgentLearningMemory::class);
        $memoryBlock = $memoryService->buildPromptMemory($category ?: 'Pembuatan Website');
        $services = [];
        $products = [];

        try {
            if (Schema::hasTable('services')) {
                $services = Service::where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(['name', 'slug', 'short_description', 'price_starting_from', 'features'])
                    ->toArray();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('products')) {
                $products = DB::table('products')
                    ->take(15)
                    ->get()
                    ->map(fn ($p) => (array) $p)
                    ->toArray();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [
            'company' => $kb,
            'services' => $services,
            'products' => $products,
            'learning_memory_block' => $memoryBlock,
            'prompt_block' => $this->formatPromptBlock($kb, $services, $products, $memoryBlock),
        ];
    }

    protected function formatPromptBlock(array $kb, array $services, array $products, string $memoryBlock = ''): string
    {
        $lines = [
            '=== KONTEKS RAG RIIL DATABASE NAZWAGRAHA.COM (WAJIB AKURAT, DILARANG HALUSINASI) ===',
            "Perusahaan: {$kb['company_name']} (Brand: {$kb['brand_name']})",
            "Alamat Resmi: {$kb['address']}",
            "WhatsApp Resmi: {$kb['phone_display']} ({$kb['whatsapp']}) | Website: {$kb['website_url']}",
            "Kebijakan Harga Disetujui: {$kb['approved_pricing_notes']}",
        ];

        if (! empty($services)) {
            $lines[] = 'Daftar Layanan Aktif (Database):';
            foreach ($services as $svc) {
                $price = ! empty($svc['price_starting_from']) ? ' | Harga Mulai: '.$svc['price_starting_from'] : '';
                $lines[] = "- {$svc['name']}{$price} — {$svc['short_description']}";
            }
        }

        if (! empty($kb['verified_service_pages'])) {
            $lines[] = 'Peta Halaman Layanan Resmi (Internal Link & Paket):';
            foreach ($kb['verified_service_pages'] as $sp) {
                $pkgStr = ! empty($sp['packages']) ? ' | Paket: '.implode(', ', $sp['packages']) : '';
                $lines[] = "- {$sp['title']} ({$sp['url']}){$pkgStr}";
            }
        }

        if (! empty($products)) {
            $lines[] = 'Daftar Produk Aktif (Database):';
            foreach ($products as $prod) {
                $name = $prod['name'] ?? ($prod['title'] ?? 'Produk IT');
                $price = isset($prod['price']) ? ' | Rp '.number_format((float) $prod['price'], 0, ',', '.') : '';
                $lines[] = "- {$name}{$price}";
            }
        }

        if (trim($memoryBlock) !== '') {
            $lines[] = '';
            $lines[] = $memoryBlock;
        }

        return implode("\n", $lines);
    }
}
