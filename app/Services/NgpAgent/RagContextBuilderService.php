<?php

namespace App\Services\NgpAgent;

use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RagContextBuilderService
{
    public function __construct(
        protected CompanyKnowledgeBase $knowledgeBase
    ) {}

    /**
     * Modul B: Kumpulkan konteks RAG riil dari tabel `services`, `products` (bila ada),
     * dan profil resmi PT. Nazwa Graha Pratama untuk mencegah halusinasi harga/spesifikasi.
     */
    public function buildContext(): array
    {
        $kb = $this->knowledgeBase->load();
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
            'prompt_block' => $this->formatPromptBlock($kb, $services, $products),
        ];
    }

    protected function formatPromptBlock(array $kb, array $services, array $products): string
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

        if (! empty($products)) {
            $lines[] = 'Daftar Produk Aktif (Database):';
            foreach ($products as $prod) {
                $name = $prod['name'] ?? ($prod['title'] ?? 'Produk IT');
                $price = isset($prod['price']) ? ' | Rp '.number_format((float) $prod['price'], 0, ',', '.') : '';
                $lines[] = "- {$name}{$price}";
            }
        }

        return implode("\n", $lines);
    }
}
