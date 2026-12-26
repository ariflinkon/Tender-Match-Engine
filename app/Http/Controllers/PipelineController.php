<?php

namespace App\Http\Controllers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Pipeline\Calendar;
use App\Modules\Pipeline\Models\ChecklistItem;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PipelineController extends Controller
{
    public const STAGES = ['new', 'reviewing', 'preparing', 'submitted', 'result'];

    public function __construct(private CurrentCompany $current, private Access $access) {}

    public function index(): Response
    {
        return Inertia::render('pipeline/index', [
            'stages' => self::STAGES,
            'items' => TrackedTender::query()->with(['tender.estimate', 'tender.workTypes', 'owner:id,name'])->latest('id')->limit(300)->get()->map(fn (TrackedTender $item): array => [
                ...$item->only(['id', 'stage', 'decision', 'outcome']), 'security_deadline' => $item->security_deadline?->toIso8601String(), 'owner' => $item->owner?->name, 'tender' => TenderPresenter::row($item->tender, null, true),
            ]),
            'calendar' => route('calendar.feed', ['user' => auth()->id(), 'key' => Calendar::key(auth()->user())]),
            'canExport' => $this->access->allows($this->current->get(), 'export'),
        ]);
    }

    public function show(TrackedTender $item): Response
    {
        $item->load(['tender.estimate', 'tender.workTypes', 'notes.user:id,name', 'checklist']);

        return Inertia::render('pipeline/show', [
            'stages' => self::STAGES,
            'team' => $this->access->allows($this->current->get(), 'team_pipeline'),
            'members' => $this->current->get()->users()->get(['users.id', 'name'])->map->only(['id', 'name']),
            'tender' => TenderPresenter::row($item->tender, null, true),
            'project_url' => $item->outcome === 'won' ? $this->projectUrl($item->tender) : null,
            'item' => [
                ...$item->only(['id', 'stage', 'owner_id', 'decision', 'decision_reason', 'outcome']), 'security_deadline' => $item->security_deadline?->setTimezone('Asia/Dhaka')->format('Y-m-d\\TH:i'),
                'notes' => $item->notes->sortByDesc('id')->values()->map(fn ($note): array => ['id' => $note->id, 'body' => $note->body, 'by' => $note->user?->name, 'at' => $note->created_at->toIso8601String()]),
                'checklist' => $item->checklist->map(fn (ChecklistItem $row): array => ['id' => $row->id, 'label' => $row->label, 'due_on' => $row->due_on?->toDateString(), 'done' => $row->done_at !== null]),
            ],
        ]);
    }

    /** Opens the form of a new project in Construction Management (called Site Log before) with what the notice says. The contract price is not in the notice, so it is left empty. */
    private function projectUrl(Tender $tender): string
    {
        return config('tender.sitelog_url').'/projects?'.http_build_query(array_filter([
            'new' => '1', 'name_bn' => mb_substr($tender->title, 0, 200), 'client' => mb_substr((string) $tender->office, 0, 200),
            'location' => $tender->district_text, 'tender' => $tender->external_id,
        ]), '', '&', PHP_QUERY_RFC3986);
    }

    public function update(TrackedTender $item, Request $request): RedirectResponse
    {
        $members = $this->current->get()->users()->pluck('users.id');
        $data = $request->validate([
            'stage' => ['sometimes', 'required', Rule::in(self::STAGES)], 'owner_id' => ['sometimes', 'nullable', Rule::in($members)],
            'decision' => 'sometimes|nullable|in:go,no_go', 'decision_reason' => 'sometimes|nullable|required_with:decision|string|max:500',
            'outcome' => 'sometimes|nullable|in:won,lost,cancelled', 'security_deadline' => 'sometimes|nullable|date_format:Y-m-d\\TH:i',
        ]);
        if (isset($data['owner_id']) && ! $this->access->allows($this->current->get(), 'team_pipeline')) {
            unset($data['owner_id']);
        }
        if (isset($data['security_deadline'])) {
            $data['security_deadline'] = now()->parse($data['security_deadline'], 'Asia/Dhaka')->utc();
        }
        $item->update($data);

        return back()->with('success', __('app.saved'));
    }

    public function note(TrackedTender $item, Request $request): RedirectResponse
    {
        $item->notes()->create([...$request->validate(['body' => 'required|string|max:3000']), 'user_id' => $request->user()->id]);

        return back();
    }

    public function addTask(TrackedTender $item, Request $request): RedirectResponse
    {
        $item->checklist()->create($request->validate(['label' => 'required|string|max:250', 'due_on' => 'nullable|date_format:Y-m-d']));

        return back();
    }

    public function toggleTask(ChecklistItem $task): RedirectResponse
    {
        $task->update(['done_at' => $task->done_at === null ? now() : null]);

        return back();
    }

    public function deleteTask(ChecklistItem $task): RedirectResponse
    {
        $task->delete();

        return back();
    }

    /** A UTF-8 CSV that Excel opens with its Bangla text intact. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        abort_unless($this->access->allows($this->current->get(), 'export'), 403);
        $audit->record('pipeline.exported');
        $items = TrackedTender::query()->with(['tender.estimate', 'owner'])->get();

        return response()->streamDownload(function () use ($items): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, array_map(fn (string $key): string => __("export.$key"), ['id', 'title', 'office', 'method', 'estimate', 'closes', 'stage', 'decision', 'reason', 'owner', 'outcome']), escape: '');
            foreach ($items as $item) {
                $tender = $item->tender;
                fputcsv($out, array_map(self::cell(...), [$tender->external_id, $tender->title, $tender->office, $tender->method, $tender->estimate?->amount, $tender->closes_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'),
                    $item->stage, $item->decision, $item->decision_reason, $item->owner?->name, $item->outcome]), escape: '');
            }
            fclose($out);
        }, 'pipeline.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Text from a tender page must not run as a formula in a spreadsheet. */
    public static function cell(?string $value): string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : (string) $value;
    }
}
