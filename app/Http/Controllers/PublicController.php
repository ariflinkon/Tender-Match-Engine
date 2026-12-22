<?php

namespace App\Http\Controllers;

use App\Modules\Site\MainSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PlainResponse;

class PublicController extends Controller
{
    /** The product page, packages and free preview are on the main site. */
    public function home(Request $request): RedirectResponse
    {
        return $request->user() === null ? redirect()->away(MainSite::url('tenders')) : redirect()->route('dashboard');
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
            'background_color' => '#F7F9F2', 'theme_color' => '#0A211F', 'icons' => [['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png']],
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
