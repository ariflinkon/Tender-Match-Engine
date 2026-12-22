<?php

namespace App\Http\Controllers;

use App\Modules\Site\MainSite;
use App\Modules\Tenders\Freshness;
use App\Modules\Tenders\Models\District;
use App\Modules\Tenders\Models\Tender;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The free preview on geckox.net: the open tenders with title, category, district and closing date, and nothing more. */
class SiteFeedController extends Controller
{
    public function __construct(private MainSite $site) {}

    public function index(Request $request, Freshness $freshness): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);
        $data = $request->validate([
            'q' => 'nullable|string|max:80', 'nature' => 'nullable|in:Works,Goods,Services', 'district' => 'nullable|string|max:40', 'sort' => 'nullable|in:newest,closing',
            'page' => 'nullable|integer|between:1,500', 'limit' => 'nullable|integer|between:1,50',
        ]);
        $like = '%'.addcslashes($data['q'] ?? '', '%_\\').'%';
        $page = Tender::query()->open()
            ->when($data['q'] ?? null, fn ($query, string $text) => $query->where(fn ($any) => $any->whereLike('title', $like)->orWhere('external_id', Money::toEnglishDigits(trim($text)))))
            ->when($data['nature'] ?? null, fn ($query, string $nature) => $nature === 'Services' ? $query->whereNotIn('nature', ['Works', 'Goods']) : $query->where('nature', $nature))
            ->when($data['district'] ?? null, fn ($query, string $code) => $query->where('district_code', $code))
            ->when(($data['sort'] ?? 'closing') === 'newest', fn ($query) => $query->orderByDesc('published_at'), fn ($query) => $query->orderBy('closes_at'))
            ->orderBy('id')->paginate((int) ($data['limit'] ?? 20), page: (int) ($data['page'] ?? 1));
        $districts = District::query()->orderBy('name_en')->get(['code', 'name_en', 'name_bn']);

        return response()->json([
            'rows' => $page->map(fn (Tender $tender): array => $this->row($tender, $districts->firstWhere('code', $tender->district_code))), 'total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(),
            'updated_at' => $freshness->summary()['checked_at'], 'districts' => $districts,
        ]);
    }

    public function show(Tender $tender, Request $request): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);

        return response()->json(['tender' => $this->row($tender, District::query()->find($tender->district_code))]);
    }

    /** @return array<string, mixed> */
    private function row(Tender $tender, ?District $district): array
    {
        return [
            ...$tender->only(['id', 'external_id', 'title', 'nature', 'method']), 'district_en' => $district->name_en ?? $tender->district_text, 'district_bn' => $district->name_bn ?? $tender->district_text,
            'published_at' => $tender->published_at?->toIso8601String(), 'closes_at' => $tender->closes_at->toIso8601String(),
        ];
    }
}
