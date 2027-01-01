<?php

namespace App\Http\Controllers;

use App\Models\LeadEvent;
use App\Services\NgpAgent\LeadQualifierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LeadTrackingController extends Controller
{
    /**
     * Endpoint ringan pelacakan klik WhatsApp & sumber lead via navigator.sendBeacon (non-blocking).
     */
    public function track(Request $request): JsonResponse
    {
        $payload = $request->all();
        if (empty($payload) && $request->getContent() !== '') {
            $decoded = json_decode($request->getContent(), true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $allowedServices = [
            'Website',
            'SEO/GEO',
            'Instalasi Jaringan LAN',
            'Pengadaan Komputer',
            'Maintenance IT',
            'General',
        ];

        $rawService = trim((string) ($payload['service_type'] ?? 'General'));
        $serviceType = in_array($rawService, $allowedServices, true)
            ? $rawService
            : LeadQualifierService::normalizeServiceType($rawService);

        $sourceUrl = Str::limit(trim((string) ($payload['source_url'] ?? $request->headers->get('referer', '/'))), 500, '');
        $ctaLabel = Str::limit(preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', trim((string) ($payload['cta_label'] ?? 'wa_click'))) ?: 'wa_click', 100, '');

        try {
            if (Schema::hasTable('lead_events')) {
                LeadEvent::create([
                    'service_type' => $serviceType,
                    'source_url' => $sourceUrl,
                    'cta_label' => $ctaLabel,
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            // fail-safe: jangan pernah ganggu pengalaman user
        }

        return response()->json(['ok' => true], 200);
    }
}
