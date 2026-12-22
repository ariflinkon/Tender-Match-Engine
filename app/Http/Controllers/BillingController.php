<?php

namespace App\Http\Controllers;

use App\Modules\Admin\Models\Setting;
use App\Modules\Billing\Access;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\Payments;
use App\Modules\Billing\Pricing;
use App\Modules\Companies\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BillingController extends Controller
{
    public function __construct(private CurrentCompany $current, private PaymentGateway $gateway, private Payments $payments) {}

    /** @return list<array<string, mixed>> */
    public static function plans(): array
    {
        return Plan::query()->with('features')->where('active', true)->orderBy('sort')->get()->map(fn (Plan $plan): array => [
            'id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name, 'features' => $plan->features->pluck('limit', 'feature'),
            'prices' => collect(Pricing::TERMS)->map(fn (int $off, int $months): string => (string) Pricing::term($plan->monthly_price, $months)),
        ])->all();
    }

    public function index(Access $access): Response
    {
        $company = $this->current->get();

        return Inertia::render('billing/index', [
            'plans' => self::plans(), 'access' => $access->summary($company), 'online' => $this->gateway->isReady(),
            'payments' => Payment::query()->with(['plan:id,name', 'invoice:id,payment_id,number'])->where('company_id', $company->id)->latest('id')->limit(50)->get()
                ->map(fn (Payment $payment): array => ['id' => $payment->id, 'plan' => $payment->plan->name, 'months' => $payment->months, 'amount' => $payment->amount, 'status' => $payment->status, 'at' => $payment->created_at->toIso8601String(), 'invoice' => $payment->invoice?->id, 'invoice_no' => $payment->invoice?->number]),
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        [$plan, $months, $coupon] = $this->order($request);

        return response()->json(Pricing::quote($plan, $months, $this->current->get()->subscription()->with('plan')->first(), $coupon));
    }

    public function checkout(Request $request): HttpResponse
    {
        [$plan, $months, $coupon] = $this->order($request);
        if (! $this->gateway->isReady()) {
            throw ValidationException::withMessages(['plan' => __('app.payment_closed')]);
        }
        $payment = $this->payments->create($this->current->get(), $request->user(), $plan, $months, $coupon);

        return Inertia::location($this->gateway->start($payment, route('billing.payment', $payment)));
    }

    /** Where the customer lands afterwards. Arriving here proves nothing, so the gateway's server is asked. */
    public function payment(int $payment): Response
    {
        $row = Payment::query()->with('plan', 'invoice')->where('company_id', $this->current->idOrFail())->findOrFail($payment);
        rescue(fn () => $this->payments->check($row));
        $row->refresh();

        return Inertia::render('billing/payment', ['payment' => ['id' => $row->id, 'status' => $row->status, 'amount' => $row->amount, 'plan' => $row->plan->name, 'months' => $row->months, 'reference' => $row->merchant_transaction_id, 'invoice' => $row->invoice?->id]]);
    }

    public function invoice(int $invoice): Response
    {
        $row = Invoice::query()->with(['company', 'payment'])->where('company_id', $this->current->idOrFail())->findOrFail($invoice);

        return Inertia::render('billing/invoice', ['invoice' => [
            ...$row->only(['number', 'lines', 'subtotal', 'vat', 'total']), 'issued_at' => $row->issued_at->toIso8601String(), 'company' => $row->company->name, 'reference' => $row->payment->merchant_transaction_id,
            'status' => $row->payment->status, 'vat_percent' => Setting::query()->find('vat_percent')?->value ?? 0,
        ]]);
    }

    /** The gateway's notification. It only tells us to go and ask, so a forged one achieves nothing. */
    public function notification(Request $request): JsonResponse
    {
        $id = $this->gateway->readNotification(mb_substr((string) $request->input('Data'), 0, 10000));
        $payment = $id === null ? null : Payment::query()->where('merchant_transaction_id', $id)->first();
        $this->payments->event($payment, 'notification');
        if ($payment !== null) {
            rescue(fn () => $this->payments->check($payment));
        }

        return response()->json(['received' => true]);
    }

    /** @return array{Plan, int, ?Coupon} */
    private function order(Request $request): array
    {
        $data = $request->validate(['plan' => ['required', Rule::exists('plans', 'id')->where('active', true)], 'months' => ['required', Rule::in(array_keys(Pricing::TERMS))], 'coupon' => 'nullable|string|max:40']);
        $coupon = null;
        if (filled($data['coupon'] ?? null)) {
            $coupon = Coupon::query()->where('code', Str::upper($data['coupon']))->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))->first() ?? throw ValidationException::withMessages(['coupon' => __('app.coupon_invalid')]);
        }

        return [Plan::query()->findOrFail($data['plan']), (int) $data['months'], $coupon];
    }
}
