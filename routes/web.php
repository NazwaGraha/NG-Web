<?php

use App\Http\Controllers\Admin\ArticleController as AdminArticleController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\InquiryController as AdminInquiryController;
use App\Http\Controllers\Admin\NgpAgentController as AdminNgpAgentController;
use App\Http\Controllers\Admin\PortfolioController as AdminPortfolioController;
use App\Http\Controllers\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Admin\ServicePageController as AdminServicePageController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\LeadTrackingController;
use App\Http\Controllers\LlmsTxtController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

// Public Front-End Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/jasa-pembuatan-website-murah', [HomeController::class, 'websiteService'])->name('services.website');
Route::get('/jasa-seo-murah', [HomeController::class, 'seoService'])->name('services.seo');
Route::get('/instalasi-jaringan-lan', [HomeController::class, 'networkService'])->name('services.network');
Route::get('/pengadaan-komputer', [HomeController::class, 'hardwareService'])->name('services.hardware');
Route::get('/konsultan-it-maintenance', [HomeController::class, 'maintenanceService'])->name('services.maintenance');
Route::get('/berita', [ArticleController::class, 'index'])->name('articles.index');
Route::get('/berita/{slug}', function (string $slug) {
    return redirect('/'.$slug, 301);
});
Route::get('/inquiry', fn () => redirect()->route('contact.index', [], 301));
Route::post('/inquiry', [InquiryController::class, 'store'])->name('inquiry.store');

// Contact Us Routes
Route::get('/contact-us', [ContactController::class, 'index'])->name('contact.index');
Route::post('/contact-us', [ContactController::class, 'send'])->name('contact.send');
Route::get('/kontak', function () {
    return redirect()->route('contact.index', [], 301);
});
Route::get('/hubungi-kami', function () {
    return redirect()->route('contact.index', [], 301);
});

// Smart 301 Redirects untuk URL Website Lama (Mengatasi 404 di Google Search Console)
Route::get('/bantuan', fn () => redirect()->route('contact.index', [], 301));
Route::get('/tentang-kami', fn () => redirect()->route('home', [], 301));
Route::get('/about', fn () => redirect()->route('home', [], 301));
Route::get('/about-us', fn () => redirect()->route('home', [], 301));
Route::get('/portofolio', fn () => redirect()->route('home', [], 301));
Route::get('/portfolio', fn () => redirect()->route('home', [], 301));
Route::get('/artikel', fn () => redirect()->route('articles.index', [], 301));
Route::get('/artikel/{any}', fn () => redirect()->route('articles.index', [], 301))->where('any', '.*');
Route::get('/blog', fn () => redirect()->route('articles.index', [], 301));
Route::get('/blog/{any}', fn () => redirect()->route('articles.index', [], 301))->where('any', '.*');
Route::get('/layanan/{slug?}', function (?string $slug = null) {
    $lower = strtolower((string) $slug);
    if (str_contains($lower, 'web')) {
        return redirect()->route('services.website', [], 301);
    }
    if (str_contains($lower, 'seo') || str_contains($lower, 'geo') || str_contains($lower, 'digital')) {
        return redirect()->route('services.seo', [], 301);
    }
    if (str_contains($lower, 'lan') || str_contains($lower, 'jaringan') || str_contains($lower, 'wifi') || str_contains($lower, 'server')) {
        return redirect()->route('services.network', [], 301);
    }
    if (str_contains($lower, 'pengadaan') || str_contains($lower, 'hardware') || str_contains($lower, 'pc')) {
        return redirect()->route('services.hardware', [], 301);
    }
    if (str_contains($lower, 'servis') || str_contains($lower, 'troubleshooting') || str_contains($lower, 'maintenance') || str_contains($lower, 'konsultan') || str_contains($lower, 'komputer')) {
        return redirect()->route('services.maintenance', [], 301);
    }

    return redirect()->route('home', [], 301);
})->where('slug', '.*');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/llms.txt', [LlmsTxtController::class, 'index'])->name('llms.txt');

// Order Attribution Tracking: Pelacakan Klik WhatsApp per Artikel & Global Lead Attribution (non-blocking)
Route::post('/api/articles/{article}/track-wa-click', [ArticleController::class, 'trackWaClick'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('api.articles.track_wa_click');

Route::post('/api/track-lead', [LeadTrackingController::class, 'track'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('api.track_lead');

// Verifikasi kepemilikan IndexNow: /{INDEXNOW_KEY}.txt
Route::get('/{indexnowKey}.txt', function (string $indexnowKey) {
    $configured = trim((string) config('ngp_agent.indexnow_key', env('INDEXNOW_KEY', '')));
    if ($configured === '' || ! hash_equals($configured, $indexnowKey)) {
        abort(404);
    }

    return response($configured, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->where('indexnowKey', '[A-Za-z0-9\-_]{8,128}')->name('indexnow.verify');

// Admin Authentication Routes
Route::prefix('admin')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
    // Global fallback for auth middleware:
    Route::get('/auth-login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('admin.login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');
});

// Protected Admin Backoffice (Strict Auth Middleware)
Route::prefix('admin')->middleware('auth')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Categories Management
    Route::resource('categories', AdminCategoryController::class)->except(['create', 'show', 'edit']);

    // Articles Management
    Route::post('/articles/generate-agent', [AdminArticleController::class, 'generateWithAgent'])->name('articles.generate_agent');
    Route::post('/articles/bulk-action', [AdminArticleController::class, 'bulkAction'])->name('articles.bulk_action');
    Route::post('/articles/{article}/regenerate', [AdminArticleController::class, 'regenerateComponent'])->name('articles.regenerate');
    Route::resource('articles', AdminArticleController::class);

    // NGP AI Agent Control Center (Dashboard, Keywords, Review Queue/E-E-A-T, Guardrail/IndexNow, Config, KB, Logs)
    Route::get('/ngp-agent', [AdminNgpAgentController::class, 'index'])->name('ngp_agent.index');
    Route::post('/ngp-agent/config', [AdminNgpAgentController::class, 'updateConfig'])->name('ngp_agent.config.update');
    Route::post('/ngp-agent/knowledge-base', [AdminNgpAgentController::class, 'updateKnowledgeBase'])->name('ngp_agent.kb.update');
    Route::post('/ngp-agent/run', [AdminNgpAgentController::class, 'runNow'])->name('ngp_agent.run');
    Route::post('/ngp-agent/test-connection', [AdminNgpAgentController::class, 'testConnection'])->name('ngp_agent.test_connection');
    Route::post('/ngp-agent/logs/{log}/retry', [AdminNgpAgentController::class, 'retryLog'])->name('ngp_agent.logs.retry');
    Route::post('/ngp-agent/keywords/generate', [AdminNgpAgentController::class, 'generateKeywords'])->name('ngp_agent.keywords.generate');
    Route::post('/ngp-agent/keywords/{opportunity}/draft', [AdminNgpAgentController::class, 'draftFromKeyword'])->name('ngp_agent.keywords.draft');
    Route::post('/ngp-agent/keywords/{opportunity}/restore', [AdminNgpAgentController::class, 'restoreKeyword'])->name('ngp_agent.keywords.restore');
    Route::post('/ngp-agent/articles/{article}/approve-publish', [AdminNgpAgentController::class, 'approveAndPublish'])->name('ngp_agent.articles.approve_publish');
    Route::post('/ngp-agent/audit-maintenance', [AdminNgpAgentController::class, 'runMaintenanceAudit'])->name('ngp_agent.audit_maintenance');
    Route::post('/ngp-agent/guardrail', [AdminNgpAgentController::class, 'updateGuardrailConfig'])->name('ngp_agent.guardrail.update');

    // Inquiries / Leads Management
    Route::get('/inquiries', [AdminInquiryController::class, 'index'])->name('inquiries.index');
    Route::patch('/inquiries/{inquiry}/status', [AdminInquiryController::class, 'updateStatus'])->name('inquiries.status');
    Route::delete('/inquiries/{inquiry}', [AdminInquiryController::class, 'destroy'])->name('inquiries.destroy');

    // Services Management (Layanan Unggulan Kami)
    Route::resource('services', AdminServiceController::class)->except(['show']);
    Route::patch('/services/{service}/toggle', [AdminServiceController::class, 'toggleStatus'])->name('services.toggle');

    // Sub-Menu Service Pages Content Management
    Route::get('/service-pages', [AdminServicePageController::class, 'index'])->name('service-pages.index');
    Route::put('/service-pages/{servicePage}', [AdminServicePageController::class, 'update'])->name('service-pages.update');
    Route::patch('/service-pages/{servicePage}/toggle', [AdminServicePageController::class, 'toggleStatus'])->name('service-pages.toggle');

    // Portfolio Management (Portofolio & Proyek Nyata)
    Route::resource('portfolios', AdminPortfolioController::class)->except(['show']);
    Route::patch('/portfolios/{portfolio}/toggle', [AdminPortfolioController::class, 'toggleStatus'])->name('portfolios.toggle');
});

// Root-Level Article Detail Route (e.g. /{slug})
// Placed at the end so all fixed system & admin routes take precedence.
// Dibatasi hanya karakter slug valid agar request file statis (.ico, .php, .txt) langsung ke fallback.
Route::get('/{slug}', [ArticleController::class, 'show'])
    ->where('slug', '[A-Za-z0-9\-_]+')
    ->name('articles.show');

// Global 404 Auto-Redirect ke Halaman Utama (301) untuk halaman HTML publik yang tidak ditemukan
// (Mengecualikan /admin/*, /api/*, request JSON, dan file aset statis seperti .css/.js/.webp/.png)
Route::fallback(function (\Illuminate\Http\Request $request) {
    if (
        $request->expectsJson()
        || $request->is('admin', 'admin/*', 'api', 'api/*')
        || preg_match('/\.(css|js|map|png|jpe?g|gif|webp|svg|ico|pdf|xml|txt|woff2?|ttf|eot|json|php)$/i', $request->path())
    ) {
        abort(404);
    }

    return redirect()->route('home', [], 301);
});
