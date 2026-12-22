<?php

namespace App\Http\Controllers;

use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use Inertia\Inertia;
use Inertia\Response;

/** What the company has now. Packages, payments and invoices are on geckox.net. */
class PlanController extends Controller
{
    public function __invoke(CurrentCompany $current, Entitlements $entitlements, Access $access): Response
    {
        $company = $current->get();
        $entitlements->refresh($company->users()->wherePivot('role', 'owner')->firstOrFail(), now: true);
        $company->unsetRelation('subscription');

        return Inertia::render('plan', ['access' => $access->summary($company), 'links' => ['plans' => MainSite::url(MainSite::tool('plans')), 'orders' => MainSite::url('account')]]);
    }
}
