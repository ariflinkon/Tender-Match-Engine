<?php

namespace App\Http\Controllers;

use App\Modules\Admin\Models\ContentPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PlainResponse;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public const PAGES = ['help', 'privacy', 'terms', 'refund', 'disclaimer'];

    public function home(): Response
    {
        return Inertia::render('public/home', ['plans' => BillingController::plans()]);
    }

    public function page(string $slug): Response
    {
        $page = ContentPage::query()->find($slug.'-'.app()->getLocale()) ?? ContentPage::query()->findOrFail($slug.'-bn');

        return Inertia::render('public/page', ['title' => $page->title, 'body' => $page->body, 'updated_at' => $page->updated_at->toIso8601String()]);
    }

    public function language(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => 'required|in:bn,en', 'digits' => 'nullable|in:bn,en']);
        $data['digits'] ??= $data['locale'];
        $request->session()->put($data);
        $request->user()?->update($data);

        return back();
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => 'Tender Match Engine', 'short_name' => 'Tender Match', 'lang' => 'bn', 'start_url' => route('dashboard'), 'scope' => route('home'), 'display' => 'standalone',
            'background_color' => '#F6F8F5', 'theme_color' => '#0E2A2B', 'icons' => [['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png']],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    /** Served from the app's own path, because a worker controls only the path it comes from. */
    public function worker(): PlainResponse
    {
        $script = 'const LATEST='.json_encode(route('push.latest')).',HOME='.json_encode(route('dashboard')).',ICON='.json_encode(asset('icon-192.png')).";\n".file_get_contents(resource_path('js/worker/push.js'));

        return response($script, 200, ['Content-Type' => 'text/javascript', 'Cache-Control' => 'no-cache']);
    }

    public function health(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
