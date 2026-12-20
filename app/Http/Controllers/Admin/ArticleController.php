<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Category;
use App\Services\NgpAgent\EeatAntiSpamGuardrailService;
use App\Services\NgpAgent\NgpAgentManager;
use App\Services\NgpAgent\SearchEngineIndexingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    /**
     * Display a listing of articles with filtering and search.
     */
    public function index(Request $request)
    {
        $query = Article::query();

        if ($request->filled('q')) {
            $search = trim($request->get('q'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%")
                    ->orWhere('focus_keyword', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->get('category'));
        }

        if ($request->filled('status')) {
            $status = $request->get('status');
            if ($status === 'published') {
                $query->published();
            } elseif ($status === 'scheduled') {
                $query->scheduled();
            } elseif ($status === 'draft') {
                $query->where('is_published', false);
            }
        }

        $articles = $query->orderByDesc('created_at')->paginate(15)->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('admin.articles.index', compact('articles', 'categories'));
    }

    /**
     * Otomatis buat artikel baru menggunakan tim NGP Agent (Strict Draft-Only Policy).
     */
    public function generateWithAgent(Request $request, NgpAgentManager $agentManager)
    {
        $customTopic = trim((string) $request->input('topic', '')) ?: null;
        $result = $agentManager->produceArticle($customTopic, 'draft', false, 'manual_web');

        if ($result['success']) {
            return redirect()->route('admin.articles.edit', $result['article']->id)
                ->with('success', $result['message']);
        }

        return back()->with('error', $result['message']);
    }

    /**
     * Generate ulang komponen spesifik artikel (content, metadata, atau image) tanpa mengubah status terbit.
     */
    public function regenerateComponent(Request $request, Article $article, NgpAgentManager $agentManager)
    {
        $validated = $request->validate([
            'component' => ['required', 'string', 'in:content,metadata,image'],
        ]);

        $component = $validated['component'];

        if ($component === 'content') {
            $updated = $agentManager->regenerateArticleContent($article);

            return redirect()->route('admin.articles.edit', $article->id)
                ->with('success', 'Konten artikel berhasil di-generate ulang ('.$updated->word_count.' kata, QC: '.$updated->quality_status.').');
        }

        if ($component === 'metadata') {
            $updated = $agentManager->regenerateArticleMetadata($article);

            return redirect()->route('admin.articles.edit', $article->id)
                ->with('success', 'Metadata SEO, GEO Direct Answer, & FAQ berhasil di-generate ulang (QC: '.$updated->quality_status.').');
        }

        $updated = $agentManager->regenerateArticleImage($article);

        return redirect()->route('admin.articles.edit', $article->id)
            ->with('success', 'Featured Image storytelling dengan logo resmi PT. Nazwa Graha Pratama berhasil di-generate ulang (QC: '.$updated->quality_status.').');
    }

    /**
     * Show the form for creating a new article.
     */
    public function create()
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.articles.create', compact('categories'));
    }

    /**
     * Store a newly created article in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:articles,slug'],
            'category' => ['required', 'string', 'max:100'],
            'excerpt' => ['required', 'string', 'max:500'],
            'content' => ['required', 'string'],
            'image_file' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,gif,svg,avif,bmp', 'max:5120'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'focus_keyword' => ['nullable', 'string', 'max:150'],
            'secondary_keywords' => ['nullable', 'string', 'max:500'],
            'lsi_keywords' => ['nullable', 'string', 'max:500'],
            'geo_target' => ['nullable', 'string', 'max:150'],
            'meta_title' => ['nullable', 'string', 'max:100'],
            'meta_description' => ['nullable', 'string', 'max:255'],
            'ai_summary' => ['nullable', 'string', 'max:1000'],
            'author' => ['nullable', 'string', 'max:100'],
            'reading_time' => ['nullable', 'string', 'max:50'],
            'publish_type' => ['nullable', 'string', 'in:immediate,schedule,draft'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        // Process Dynamic FAQs
        $faqs = [];
        if ($request->has('faq_questions') && is_array($request->faq_questions)) {
            foreach ($request->faq_questions as $index => $q) {
                $q = trim($q ?? '');
                $a = trim($request->faq_answers[$index] ?? '');
                if (! empty($q) && ! empty($a)) {
                    $faqs[] = [
                        'question' => $q,
                        'answer' => $a,
                    ];
                }
            }
        }
        $validated['faqs'] = ! empty($faqs) ? $faqs : null;

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        // Handle Image Upload with full extensions support (jpg, png, webp, gif, svg, avif, bmp)
        if ($request->hasFile('image_file')) {
            $file = $request->file('image_file');
            $extension = strtolower($file->getClientOriginalExtension());
            $filename = time().'_'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$extension;

            // Ensure directory exists
            $destinationPath = public_path('assets/images/articles');
            if (! file_exists($destinationPath)) {
                mkdir($destinationPath, 0755, true);
            }

            $file->move($destinationPath, $filename);
            $validated['image'] = 'assets/images/articles/'.$filename;
        } elseif (! empty($validated['image_url'])) {
            $validated['image'] = $validated['image_url'];
        } else {
            $validated['image'] = 'assets/images/article-1.webp';
        }

        unset($validated['image_file'], $validated['image_url']);

        $validated['image_alt'] = ! empty($validated['image_alt']) ? $validated['image_alt'] : $validated['title'];
        $validated['author'] = ! empty($validated['author']) ? $validated['author'] : 'Tim IT NazwaGraha';
        $validated['reading_time'] = ! empty($validated['reading_time']) ? $validated['reading_time'] : '5 Menit Baca';
        $validated['geo_target'] = ! empty($validated['geo_target']) ? $validated['geo_target'] : 'Bogor, Ciawi, Jawa Barat';

        // Handle Publishing & Scheduling Logic
        $publishType = $request->input('publish_type');
        if ($publishType === 'draft') {
            $validated['is_published'] = false;
            $validated['published_at'] = $request->filled('published_at') ? Carbon::parse($request->published_at) : null;
        } elseif ($publishType === 'schedule') {
            $validated['is_published'] = true;
            $validated['published_at'] = $request->filled('published_at')
                ? Carbon::parse($request->published_at)
                : now()->addDay();
        } elseif ($publishType === 'immediate') {
            $validated['is_published'] = true;
            $validated['published_at'] = now();
        } else {
            // Direct boolean fallback
            $validated['is_published'] = $request->boolean('is_published', true);
            if ($request->filled('published_at')) {
                $validated['published_at'] = Carbon::parse($request->published_at);
            } else {
                $validated['published_at'] = $validated['is_published'] ? now() : null;
            }
        }
        unset($validated['publish_type']);

        $article = Article::create($validated);

        if ($article->isLive()) {
            $article->update([
                'review_status' => 'published',
                'published_quota_week' => app(EeatAntiSpamGuardrailService::class)->currentQuotaWeek(),
            ]);
            app(SearchEngineIndexingService::class)->pingUrl(route('articles.show', $article->slug));
        }

        $statusMsg = $article->isScheduled()
            ? ' dijadwalkan tayang pada '.$article->published_at->format('d M Y H:i')
            : ($article->is_published ? ' berhasil diterbitkan (live)' : ' disimpan sebagai draft');

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel "'.$article->title.'"'.$statusMsg.'.');
    }

    /**
     * Show the form for editing the specified article.
     */
    public function edit(Article $article)
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.articles.edit', compact('article', 'categories'));
    }

    /**
     * Update the specified article in storage.
     */
    public function update(Request $request, Article $article)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('articles', 'slug')->ignore($article->id)],
            'category' => ['required', 'string', 'max:100'],
            'excerpt' => ['required', 'string', 'max:500'],
            'content' => ['required', 'string'],
            'image_file' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,gif,svg,avif,bmp', 'max:5120'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'focus_keyword' => ['nullable', 'string', 'max:150'],
            'secondary_keywords' => ['nullable', 'string', 'max:500'],
            'lsi_keywords' => ['nullable', 'string', 'max:500'],
            'geo_target' => ['nullable', 'string', 'max:150'],
            'meta_title' => ['nullable', 'string', 'max:100'],
            'meta_description' => ['nullable', 'string', 'max:255'],
            'ai_summary' => ['nullable', 'string', 'max:1000'],
            'author' => ['nullable', 'string', 'max:100'],
            'reading_time' => ['nullable', 'string', 'max:50'],
            'publish_type' => ['nullable', 'string', 'in:immediate,schedule,draft'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        // Process Dynamic FAQs
        $faqs = [];
        if ($request->has('faq_questions') && is_array($request->faq_questions)) {
            foreach ($request->faq_questions as $index => $q) {
                $q = trim($q ?? '');
                $a = trim($request->faq_answers[$index] ?? '');
                if (! empty($q) && ! empty($a)) {
                    $faqs[] = [
                        'question' => $q,
                        'answer' => $a,
                    ];
                }
            }
        }
        $validated['faqs'] = ! empty($faqs) ? $faqs : null;

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        // Handle Image Upload
        if ($request->hasFile('image_file')) {
            $file = $request->file('image_file');
            $extension = strtolower($file->getClientOriginalExtension());
            $filename = time().'_'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$extension;

            $destinationPath = public_path('assets/images/articles');
            if (! file_exists($destinationPath)) {
                mkdir($destinationPath, 0755, true);
            }

            $file->move($destinationPath, $filename);
            $validated['image'] = 'assets/images/articles/'.$filename;
        } elseif (! empty($validated['image_url'])) {
            $validated['image'] = $validated['image_url'];
        }

        unset($validated['image_file'], $validated['image_url']);

        $validated['image_alt'] = ! empty($validated['image_alt']) ? $validated['image_alt'] : ($article->image_alt ?: $validated['title']);
        $validated['author'] = ! empty($validated['author']) ? $validated['author'] : ($article->author ?? 'Tim IT NazwaGraha');
        $validated['reading_time'] = ! empty($validated['reading_time']) ? $validated['reading_time'] : ($article->reading_time ?? '5 Menit Baca');
        $validated['geo_target'] = ! empty($validated['geo_target']) ? $validated['geo_target'] : ($article->geo_target ?? 'Bogor, Ciawi, Jawa Barat');

        // Publishing & Scheduling Update
        $publishType = $request->input('publish_type');
        if ($publishType === 'draft') {
            $validated['is_published'] = false;
        } elseif ($publishType === 'schedule') {
            $validated['is_published'] = true;
            $validated['published_at'] = $request->filled('published_at')
                ? Carbon::parse($request->published_at)
                : ($article->published_at && $article->published_at->isFuture() ? $article->published_at : now()->addDay());
        } elseif ($publishType === 'immediate') {
            $validated['is_published'] = true;
            $validated['published_at'] = $article->published_at && $article->published_at->isPast() ? $article->published_at : now();
        } else {
            // Direct boolean fallback
            if ($request->has('is_published')) {
                $validated['is_published'] = $request->boolean('is_published');
            }
            if ($request->filled('published_at')) {
                $validated['published_at'] = Carbon::parse($request->published_at);
            } elseif (! empty($validated['is_published']) && ! $article->published_at) {
                $validated['published_at'] = now();
            }
        }
        unset($validated['publish_type']);

        $wasPublished = (bool) $article->is_published;
        $article->update($validated);

        // Jika berubah dari Draft / pending_review menjadi Terbit (Live), catat kuota mingguan, sinkron status keyword & ping IndexNow
        if (! $wasPublished && $article->fresh()->isLive()) {
            $article->update([
                'review_status' => 'published',
                'published_quota_week' => app(EeatAntiSpamGuardrailService::class)->currentQuotaWeek(),
            ]);
            if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
                \App\Models\NgpAgentKeywordOpportunity::where('article_id', $article->id)
                    ->update(['status' => 'published']);
            }
            app(SearchEngineIndexingService::class)->pingUrl(route('articles.show', $article->slug));
        }

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel "'.$article->title.'" berhasil diperbarui.');
    }

    /**
     * Aksi massal (bulk action) untuk menerbitkan, menjadikan draft, atau menghapus artikel terpilih.
     */
    public function bulkAction(Request $request)
    {
        $validated = $request->validate([
            'article_ids' => ['required', 'array', 'min:1'],
            'article_ids.*' => ['integer', 'exists:articles,id'],
            'action' => ['required', 'string', 'in:publish,draft,delete'],
        ], [
            'article_ids.required' => 'Silakan pilih minimal satu artikel terlebih dahulu.',
            'article_ids.min' => 'Silakan pilih minimal satu artikel terlebih dahulu.',
        ]);

        $ids = array_values(array_unique($validated['article_ids']));
        $count = count($ids);

        if ($validated['action'] === 'publish') {
            $articles = Article::whereIn('id', $ids)->get();
            $quotaWeek = app(EeatAntiSpamGuardrailService::class)->currentQuotaWeek();
            $indexer = app(SearchEngineIndexingService::class);
            foreach ($articles as $article) {
                $wasPublished = (bool) $article->is_published;
                $article->is_published = true;
                $article->review_status = 'published';
                $article->published_quota_week = $quotaWeek;
                if (! $article->published_at || $article->published_at->isFuture()) {
                    $article->published_at = now();
                }
                $article->save();
                if (! $wasPublished) {
                    if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
                        \App\Models\NgpAgentKeywordOpportunity::where('article_id', $article->id)
                            ->update(['status' => 'published']);
                    }
                    $indexer->pingUrl(route('articles.show', $article->slug));
                }
            }

            return back()->with('success', $count.' artikel terpilih berhasil diubah menjadi TERBIT (Live) & diping ke IndexNow.');
        }

        if ($validated['action'] === 'draft') {
            Article::whereIn('id', $ids)->update(['is_published' => false]);

            return back()->with('success', $count.' artikel terpilih berhasil diubah menjadi DRAFT.');
        }

        Article::whereIn('id', $ids)->delete();

        return back()->with('success', $count.' artikel terpilih berhasil dihapus secara permanen.');
    }

    /**
     * Remove the specified article from storage.
     */
    public function destroy(Article $article)
    {
        $title = $article->title;
        $article->delete();

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel "'.$title.'" berhasil dihapus.');
    }
}
