<?php

namespace App\Http\Controllers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Companies\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The owner lets support see the company's data for 24 hours, or takes that back. */
class SupportConsentController extends Controller
{
    public function __invoke(Request $request, CurrentCompany $current, AuditLogger $audit): RedirectResponse
    {
        $allow = $request->validate(['allow' => 'required|boolean'])['allow'];
        $current->get()->update(['support_access_until' => $allow ? now()->addDay() : null]);
        $audit->record($allow ? 'support.allowed' : 'support.withdrawn');

        return back()->with('success', __('app.saved'));
    }
}
