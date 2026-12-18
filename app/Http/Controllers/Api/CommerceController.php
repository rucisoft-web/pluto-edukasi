<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipSeat;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookReceipt;
use App\Services\Billing;
use App\Services\Memberships;
use App\Support\Money;
use App\Support\Perm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Bab 7 & 8: paket, kontrak, seat, invoice, pembayaran. */
class CommerceController extends Controller
{
    public function __construct(private Memberships $ms, private Billing $bill) {}

    public function plans()
    {
        $this->can('membership.view');
        return ['data' => MembershipPlan::orderBy('code')->orderByDesc('version')->get()];
    }

    /** MEM-01: paket berversi; perubahan harga = versi baru (kontrak lama memakai tarif historis). */
    public function savePlan(Request $r, ?int $id = null)
    {
        $this->can('membership.edit');
        $d = $r->validate(['code' => 'required|alpha_dash|max:30', 'name' => 'required|max:120', 'type' => 'required|in:free,trial,workshop,individual,school,government,sponsored',
            'price' => 'required|numeric|min:0', 'duration_months' => 'required|integer|min:1|max:60', 'ai_quota' => 'nullable|integer|min:0', 'features' => 'array', 'features.*' => 'string|max:40',
            'default_seats' => 'required|integer|min:1', 'effective_from' => 'required|date', 'notes' => 'nullable|max:1000']);
        $d['price'] = Money::str(Money::cents((string) $d['price']));
        $old = $id ? MembershipPlan::findOrFail($id) : null;
        $version = (int) MembershipPlan::where('code', $d['code'])->max('version') + 1;
        if ($old) {
            $old->forceFill(['active' => false, 'effective_to' => \Illuminate\Support\Carbon::parse($d['effective_from'])->subDay()->toDateString()])->save();
        }
        $p = MembershipPlan::create($d + ['version' => $version, 'active' => true]);
        AuditLog::record('paket_versi_baru', $p, $old?->only(['code', 'version', 'price']), $p->only(['code', 'version', 'price', 'features']), $this->me());
        return $p;
    }

    public function contracts(Request $r)
    {
        $this->can('membership.view');
        $q = Membership::with('plan:id,code,name,type', 'payerOrg:id,name', 'payerUser:id,name', 'school:id,name,npsn')
            ->withCount(['seats as seats_active' => fn ($x) => $x->where('valid_to', '>=', now()->toDateString())]);
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        if ($r->boolean('expiring')) {
            $q->whereIn('status', ['active', 'trial'])->whereBetween('period_end', [now()->toDateString(), now()->addDays(30)->toDateString()]);
        }
        if ($r->filled('q')) {
            $s = $r->query('q');
            $q->where(fn ($x) => $x->where('number', 'like', "%$s%")->orWhereHas('payerOrg', fn ($y) => $y->where('name', 'like', "%$s%"))->orWhereHas('school', fn ($y) => $y->where('name', 'like', "%$s%")));
        }
        return $this->page($q->orderByDesc('id'), $r, fn ($m) => $m->toArray() + ['expiring_soon' => $m->expiring_soon]);
    }

    public function contract(int $id)
    {
        $this->can('membership.view');
        $m = Membership::with('plan', 'payerOrg', 'payerUser:id,name,email', 'school', 'workshop:id,code,name')->findOrFail($id);
        $finance = Perm::can($this->me(), 'billing.view');
        return ['contract' => $m->toArray() + ['expiring_soon' => $m->expiring_soon],
            'seats' => MembershipSeat::with('user:id,name,email,uuid')->where('membership_id', $m->id)->orderByDesc('valid_to')->orderBy('id')->get(),
            'seats_active' => MembershipSeat::where('membership_id', $m->id)->where('valid_to', '>=', now()->toDateString())->count(),
            'invoices' => $finance ? Invoice::where('membership_id', $m->id)->orderBy('id')->get() : [],
            'renewals' => Membership::where('renewed_from_id', $m->id)->get(['id', 'number', 'status', 'period_start', 'period_end']),
            'previous' => $m->renewed_from_id ? Membership::find($m->renewed_from_id, ['id', 'number', 'status', 'period_start', 'period_end']) : null,
            'audit' => AuditLog::with('actor:id,name')->where('entity_type', 'Membership')->where('entity_id', (string) $m->id)->orderByDesc('id')->get()];
    }

    public function createContract(Request $r)
    {
        $this->can('membership.edit');
        $d = $r->validate(['plan_id' => 'required|exists:membership_plans,id', 'payer_org_id' => 'nullable|exists:organizations,id', 'payer_user_id' => 'nullable|exists:users,id',
            'school_id' => 'nullable|exists:schools,id', 'funding_source' => ['required', Rule::in(array_keys(Memberships::FUNDING))], 'period_start' => 'required|date',
            'months' => 'required|integer|min:1|max:60', 'price' => 'nullable|numeric|min:0', 'seat_limit' => 'required|integer|min:1|max:100000', 'workshop_id' => 'nullable|exists:workshops,id', 'notes' => 'nullable|max:1000']);
        if (empty($d['payer_org_id']) && empty($d['payer_user_id'])) {
            abort(422, 'Pihak pembayar wajib diisi.');
        }
        if (isset($d['price'])) {
            $d['price'] = Money::str(Money::cents((string) $d['price']));
        }
        return $this->ms->create($d, $this->me());
    }

    public function activate(Request $r, int $id)
    {
        $this->can('membership.edit');
        return $this->ms->activate(Membership::findOrFail($id), $this->me(), $r->input('approval_ref') ?: null);
    }

    public function contractStatus(Request $r, int $id)
    {
        $this->can('membership.edit');
        $d = $r->validate(['to' => 'required|in:suspended,cancelled', 'reason' => 'required|min:5|max:300']);
        return $this->ms->setStatus(Membership::findOrFail($id), $d['to'], $d['reason'], $this->me());
    }

    public function renew(Request $r, int $id)
    {
        $this->can('membership.edit');
        $this->can('billing.edit');
        $d = $r->validate(['approval_ref' => 'nullable|max:100', 'months' => 'required|integer|min:1|max:60', 'price' => 'nullable|numeric|min:0', 'seat_limit' => 'nullable|integer|min:1', 'plan_id' => 'nullable|exists:membership_plans,id']);
        return $this->ms->renew(Membership::findOrFail($id), $d, $this->me());
    }

    public function addSeat(Request $r, int $id)
    {
        $this->can('membership.edit');
        $d = $r->validate(['email' => 'required|email', 'valid_from' => 'nullable|date']);
        $u = User::where('email', strtolower($d['email']))->where('kind', 'guru')->first() ?? abort(422, 'Akun guru dengan email tersebut tidak ditemukan.');
        return $this->ms->allocate(Membership::findOrFail($id), $u, $d['valid_from'] ?? null, $this->me());
    }

    public function transferSeat(Request $r, int $id, int $sid)
    {
        $this->can('membership.edit');
        $d = $r->validate(['email' => 'required|email', 'effective' => 'required|date', 'reason' => 'required|min:5|max:200']);
        $u = User::where('email', strtolower($d['email']))->where('kind', 'guru')->first() ?? abort(422, 'Akun guru penerima tidak ditemukan.');
        return $this->ms->transfer(MembershipSeat::where('membership_id', $id)->findOrFail($sid), $u, $d['effective'], $d['reason'], $this->me());
    }

    public function endSeat(Request $r, int $id, int $sid)
    {
        $this->can('membership.edit');
        $d = $r->validate(['date' => 'required|date', 'reason' => 'required|min:5|max:200']);
        return $this->ms->endSeat(MembershipSeat::where('membership_id', $id)->findOrFail($sid), $d['date'], $d['reason'], $this->me());
    }

    // ---------------------------------------------------------------- Billing
    public function invoices(Request $r)
    {
        $this->can('billing.view');
        $q = Invoice::with('payerOrg:id,name');
        if ($r->filled('status')) {
            $q->whereIn('status', explode(',', $r->query('status')));
        }
        if ($r->filled('q')) {
            $s = $r->query('q');
            $q->where(fn ($x) => $x->where('number', 'like', "%$s%")->orWhere('payer_name', 'like', "%$s%"));
        }
        return $this->page($q->orderByDesc('id'), $r, fn ($i) => $i->toArray() + ['balance' => Money::str(Billing::balanceCents($i))]);
    }

    public function invoice(int $id)
    {
        $this->can('billing.view');
        $i = Invoice::with('items', 'credits', 'allocations.payment', 'membership.plan', 'payerOrg')->findOrFail($id);
        return ['invoice' => $i, 'balance' => Money::str(Billing::balanceCents($i)),
            'audit' => AuditLog::with('actor:id,name')->where('entity_type', 'Invoice')->where('entity_id', (string) $i->id)->orderByDesc('id')->get()];
    }

    public function createInvoice(Request $r)
    {
        $this->can('billing.edit');
        if ($r->filled('membership_id')) {
            return $this->bill->fromMembership(Membership::findOrFail($r->integer('membership_id')), $this->me(), $r->input('discount'));
        }
        [$head, $items] = $this->invoicePayload($r);
        return $this->bill->create($head, $items, $this->me());
    }

    private function invoicePayload(Request $r): array
    {
        $d = $r->validate(['payer_name' => 'required|max:200', 'payer_org_id' => 'nullable|exists:organizations,id', 'billing_address' => 'nullable|max:255', 'period_start' => 'nullable|date', 'period_end' => 'nullable|date',
            'funding_source' => 'nullable|max:20', 'notes' => 'nullable|max:1000', 'items' => 'required|array|min:1', 'items.*.description' => 'required|max:255',
            'items.*.quantity' => 'required|numeric|min:0.01', 'items.*.months' => 'nullable|integer|min:1', 'items.*.unit_price' => 'required|numeric|min:0', 'items.*.discount' => 'nullable|numeric|min:0', 'items.*.tax_rate' => 'nullable|numeric|min:0|max:100']);
        $items = array_map(fn ($it) => array_map(fn ($v) => is_float($v) || is_int($v) ? (string) $v : $v, $it), $d['items']);
        unset($d['items']);
        return [$d, $items];
    }

    public function updateInvoice(Request $r, int $id)
    {
        $this->can('billing.edit');
        [$head, $items] = $this->invoicePayload($r);
        return $this->bill->updateDraft(Invoice::findOrFail($id), $head, $items, $this->me());
    }

    public function issueInvoice(int $id)
    {
        $this->can('billing.edit');
        return $this->bill->issue(Invoice::findOrFail($id), $this->me());
    }

    public function voidInvoice(Request $r, int $id)
    {
        $this->can('billing.edit');
        return $this->bill->void(Invoice::findOrFail($id), $r->validate(['reason' => 'required|min:5|max:300'])['reason'], $this->me());
    }

    public function creditInvoice(Request $r, int $id)
    {
        $this->can('billing.edit');
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'reason' => 'required|min:5|max:300']);
        return $this->bill->credit(Invoice::findOrFail($id), (string) $d['amount'], $d['reason'], $this->me());
    }

    public function printInvoice(int $id)
    {
        $this->can('billing.view');
        $i = Invoice::with('items', 'credits', 'allocations.payment', 'payerOrg')->findOrFail($id);
        if ($i->status === 'draft') {
            abort(422, 'Invoice draft belum dapat dicetak.');
        }
        return view('documents.invoice', ['inv' => $i, 'balance' => Billing::balanceCents($i)]);
    }

    public function payments(Request $r)
    {
        $this->can('billing.view');
        $q = Payment::with('allocations.invoice:id,number');
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        return $this->page($q->orderByDesc('id'), $r);
    }

    public function recordPayment(Request $r)
    {
        $this->can('billing.edit');
        $d = $r->validate(['external_ref' => 'required|max:80', 'method' => 'required|in:transfer,manual', 'amount' => 'required|numeric|min:0.01', 'paid_at' => 'required|date', 'payer_name' => 'nullable|max:200',
            'proof' => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png']);
        if ($r->hasFile('proof')) {
            $d['proof_path'] = $r->file('proof')->store('private/payments', 'local');
            $d['proof_name'] = $r->file('proof')->getClientOriginalName();
        }
        unset($d['proof']);
        $d['amount'] = (string) $d['amount'];
        return $this->bill->record($d, $this->me());
    }

    public function allocatePayment(Request $r, int $id)
    {
        $this->can('billing.edit');
        $d = $r->validate(['allocations' => 'required|array|min:1', 'allocations.*' => 'required|numeric|min:0.01']);
        return $this->bill->verifyAndAllocate(Payment::findOrFail($id), array_map('strval', $d['allocations']), $this->me());
    }

    public function rejectPayment(Request $r, int $id)
    {
        $this->can('billing.edit');
        return $this->bill->reject(Payment::findOrFail($id), $r->validate(['reason' => 'required|min:5|max:300'])['reason'], $this->me());
    }

    public function paymentProof(int $id)
    {
        $this->can('billing.view');
        $p = Payment::findOrFail($id);
        abort_unless($p->proof_path && Storage::disk('local')->exists($p->proof_path), 404);
        return Storage::disk('local')->download($p->proof_path, $p->proof_name);
    }

    /** BIL-07: ringkasan piutang, pendapatan kontraktual, penerimaan kas. */
    public function summary()
    {
        $this->can('billing.view');
        $open = Invoice::whereIn('status', ['issued', 'partially_paid', 'overdue'])->get();
        $aging = ['belum_jatuh_tempo' => 0, '1_30' => 0, '31_60' => 0, '61_90' => 0, 'lebih_90' => 0];
        foreach ($open as $i) {
            $b = Billing::balanceCents($i);
            $days = $i->due_at && $i->due_at->isPast() ? (int) $i->due_at->diffInDays(now()) : 0;
            $k = $days <= 0 ? 'belum_jatuh_tempo' : ($days <= 30 ? '1_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : 'lebih_90')));
            $aging[$k] += $b;
        }
        $mrr = 0;
        foreach (Membership::where('status', 'active')->get() as $m) {
            $mrr += Money::mul($m->seat_limit, Money::cents($m->price));
        }
        $contract = 0;
        foreach (Invoice::whereNotIn('status', ['draft', 'void'])->get() as $i) {
            $contract += Money::cents($i->total) - Money::cents($i->credit_amount);
        }
        $cash = Payment::where('status', 'verified')->get()->sum(fn ($p) => Money::cents($p->amount));
        $res = ['aging' => array_map(fn ($c) => Money::str($c), $aging), 'receivable' => Money::str(array_sum($aging)), 'contract_revenue' => Money::str($contract), 'cash_received' => Money::str($cash),
            'pending_payments' => Payment::where('status', 'pending')->count(), 'overdue_count' => $open->where('status', 'overdue')->count()];
        if (Perm::can($this->me(), 'finance.internal')) {
            $res['mrr'] = Money::str($mrr);
            $res['arr'] = Money::str($mrr * 12);
        }
        return $res;
    }

    public function webhooks()
    {
        $this->can('billing.view');
        return ['data' => WebhookReceipt::latest()->limit(100)->get()];
    }
}
