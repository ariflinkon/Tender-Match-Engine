<?php

namespace App\Http\Controllers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\CompanyDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Company papers. Dates are enough; a file is optional and stays outside the web root. */
class VaultController extends Controller
{
    public const TYPES = ['trade_licence', 'tax_certificate', 'vat_certificate', 'enlistment', 'egp_registration', 'electrical_licence', 'bank_solvency', 'credit_line', 'audit_report', 'completion_certificate', 'other'];

    private const RULES = ['label' => 'nullable|string|max:120', 'issued_on' => 'nullable|date_format:Y-m-d', 'expires_on' => 'nullable|date_format:Y-m-d|after_or_equal:issued_on', 'file' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png'];

    public function index(): Response
    {
        return Inertia::render('documents', [
            'types' => self::TYPES,
            'documents' => CompanyDocument::query()->orderByRaw('expires_on is null')->orderBy('expires_on')->get()->map(fn (CompanyDocument $document): array => [
                ...$document->only(['id', 'type', 'label', 'original_name']), 'issued_on' => $document->issued_on?->toDateString(), 'expires_on' => $document->expires_on?->toDateString(),
                'link' => $document->path === null ? null : URL::temporarySignedRoute('documents.file', now()->addMinutes(10), $document),
            ]),
        ]);
    }

    public function store(Request $request, CurrentCompany $current): RedirectResponse
    {
        $data = $request->validate(['type' => 'required|in:'.implode(',', self::TYPES), ...self::RULES]);
        CompanyDocument::query()->create([...array_diff_key($data, ['file' => 1]), ...$this->keep($request, $current)]);

        return back()->with('success', __('app.saved'));
    }

    public function update(CompanyDocument $document, Request $request, CurrentCompany $current): RedirectResponse
    {
        $data = $request->validate(self::RULES);
        $file = $this->keep($request, $current);
        if ($file !== [] && $document->path !== null) {
            Storage::disk('local')->delete($document->path);
        }
        $document->update([...array_diff_key($data, ['file' => 1]), ...$file]);

        return back()->with('success', __('app.saved'));
    }

    public function destroy(CompanyDocument $document): RedirectResponse
    {
        if ($document->path !== null) {
            Storage::disk('local')->delete($document->path);
        }
        $document->delete();

        return back();
    }

    public function file(CompanyDocument $document, AuditLogger $audit): StreamedResponse
    {
        abort_if($document->path === null || ! Storage::disk('local')->exists($document->path), 404);
        $audit->record('document.opened', ['document' => $document->id]);

        return Storage::disk('local')->download($document->path, $document->original_name, ['Content-Type' => $document->mime]);
    }

    /** @return array<string, string> */
    private function keep(Request $request, CurrentCompany $current): array
    {
        $file = $request->file('file');

        return $file === null ? [] : ['path' => $file->store('vault/'.$current->idOrFail(), 'local'), 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $file->getMimeType()];
    }
}
