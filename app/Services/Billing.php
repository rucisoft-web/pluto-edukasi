<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Models\WebhookReceipt;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Bab 8: invoice, pembayaran, rekonsiliasi.
 * Total = Σ(qty × bulan × tarif − diskon) + pajak; Saldo = total − pembayaran teralokasi − kredit. Semua dalam sen (tanpa float).
 */
class Billing
{
    public const STATUSES = ['draft' => 'Draft', 'issued' => 'Terbit', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Jatuh tempo', 'void' => 'Batal (void)'];

    public static function balanceCents(Invoice $i): int
    {
        return Money::cents($i->total) - Money::cents($i->paid_amount) - Money::cents($i->credit_amount);
    }

    /** $items: [description, quantity, months, unit_price, discount, tax_rate, membership_id] */
    public function create(array $head, array $items, User $actor): Invoice
    {
        if (! $items) {
            abort(422, 'Invoice memerlukan minimal satu item.');
        }
        return DB::transaction(function () use ($head, $items, $actor) {
            $inv = Invoice::create([
                'membership_id' => $head['membership_id'] ?? null, 'payer_org_id' => $head['payer_org_id'] ?? null, 'payer_user_id' => $head['payer_user_id'] ?? null,
                'payer_name' => $head['payer_name'], 'billing_address' => $head['billing_address'] ?? null, 'period_start' => $head['period_start'] ?? null,
                'period_end' => $head['period_end'] ?? null, 'funding_source' => $head['funding_source'] ?? null, 'notes' => $head['notes'] ?? null,
                'status' => 'draft', 'created_by' => $actor->id,
            ]);
            $this->writeItems($inv, $items);
            AuditLog::record('invoice_draft', $inv, null, ['total' => $inv->total, 'payer' => $inv->payer_name], $actor);
            return $inv->fresh('items');
        });
    }

    private function writeItems(Invoice $inv, array $items): void
    {
        $sub = 0; $disc = 0; $tax = 0;
        $inv->items()->delete();
        foreach ($items as $it) {
            $qty = (string) $it['quantity'];
            $months = max(1, (int) ($it['months'] ?? 1));
            $price = Money::cents($it['unit_price']);
            $gross = Money::mul($qty, $price) * $months;
            $d = Money::cents($it['discount'] ?? 0);
            if ($d < 0 || $d > $gross) {
                abort(422, 'Diskon item tidak valid.');
            }
            $rate = (string) ($it['tax_rate'] ?? config('hub.tax_rate'));
            $t = Money::pct($gross - $d, $rate);
            InvoiceItem::create([
                'invoice_id' => $inv->id, 'membership_id' => $it['membership_id'] ?? null, 'description' => $it['description'],
                'quantity' => $qty, 'months' => $months, 'unit_price' => Money::str($price), 'discount' => Money::str($d),
                'tax_rate' => $rate, 'tax' => Money::str($t), 'line_total' => Money::str($gross - $d + $t),
            ]);
            $sub += $gross; $disc += $d; $tax += $t;
        }
        $inv->forceFill(['subtotal' => Money::str($sub), 'discount' => Money::str($disc), 'tax' => Money::str($tax), 'total' => Money::str($sub - $disc + $tax)])->save();
    }

    public function updateDraft(Invoice $inv, array $head, array $items, User $actor): Invoice
    {
        if ($inv->status !== 'draft') {
            abort(422, 'Invoice yang sudah terbit tidak dapat diedit. Gunakan credit note atau void.');
        }
        return DB::transaction(function () use ($inv, $head, $items, $actor) {
            $before = $inv->only(['payer_name', 'total']);
            $inv->fill(array_intersect_key($head, array_flip(['payer_name', 'billing_address', 'period_start', 'period_end', 'notes', 'funding_source'])))->save();
            $this->writeItems($inv, $items);
            AuditLog::record('invoice_draft_diubah', $inv, $before, $inv->only(['payer_name', 'total']), $actor);
            return $inv->fresh('items');
        });
    }

    /** Invoice dari kontrak: seat × bulan × tarif snapshot. Contoh 50 × 12 × 100.000 = 60.000.000. */
    public function fromMembership(Membership $m, User $actor, ?string $discount = null): Invoice
    {
        $months = $m->period_start->diffInMonths($m->period_end->copy()->addDay());
        $payer = $m->payerOrg?->name ?? $m->payerUser?->name ?? $m->school?->name ?? 'Pembayar';
        return $this->create([
            'membership_id' => $m->id, 'payer_org_id' => $m->payer_org_id, 'payer_user_id' => $m->payer_user_id, 'payer_name' => $payer,
            'billing_address' => $m->payerOrg?->address ?? $m->school?->address, 'period_start' => $m->period_start, 'period_end' => $m->period_end, 'funding_source' => $m->funding_source,
        ], [[
            'description' => $m->plan->name.' · '.$m->seat_limit.' seat × '.(int) $months.' bulan ('.$m->number.')',
            'quantity' => $m->seat_limit, 'months' => (int) $months, 'unit_price' => $m->price, 'discount' => $discount ?? 0, 'membership_id' => $m->id,
        ]], $actor);
    }

    public function issue(Invoice $inv, User $actor, ?int $dueDays = null): Invoice
    {
        return DB::transaction(function () use ($inv, $actor, $dueDays) {
            $inv = Invoice::lockForUpdate()->findOrFail($inv->id);
            if ($inv->status !== 'draft') {
                abort(422, 'Hanya invoice draft yang dapat diterbitkan.');
            }
            $prefix = 'INV/'.now()->format('Y/m').'/';
            $last = Invoice::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
            $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
            $inv->forceFill(['number' => $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'status' => 'issued', 'issued_at' => now(),
                'due_at' => now()->addDays($dueDays ?? config('hub.invoice_due_days'))->toDateString()])->save();
            AuditLog::record('invoice_terbit', $inv, ['status' => 'draft'], ['status' => 'issued', 'nomor' => $inv->number, 'total' => $inv->total], $actor);
            return $inv;
        });
    }

    public function void(Invoice $inv, string $reason, User $actor): Invoice
    {
        return DB::transaction(function () use ($inv, $reason, $actor) {
            $inv = Invoice::lockForUpdate()->findOrFail($inv->id);
            if ($inv->status === 'void' || $inv->allocations()->exists()) {
                abort(422, 'Invoice yang sudah menerima pembayaran tidak dapat di-void. Gunakan credit note.');
            }
            $before = ['status' => $inv->status];
            $inv->forceFill(['status' => 'void', 'void_reason' => $reason])->save();
            AuditLog::record('invoice_void', $inv, $before, ['status' => 'void', 'alasan' => $reason], $actor);
            return $inv;
        });
    }

    public function credit(Invoice $inv, string $amount, string $reason, User $actor): CreditNote
    {
        return DB::transaction(function () use ($inv, $amount, $reason, $actor) {
            $inv = Invoice::lockForUpdate()->findOrFail($inv->id);
            if (! in_array($inv->status, ['issued', 'partially_paid', 'overdue', 'paid'], true)) {
                abort(422, 'Credit note hanya untuk invoice yang sudah terbit.');
            }
            $c = Money::cents($amount);
            if ($c <= 0 || $c > self::balanceCents($inv)) {
                abort(422, 'Nilai kredit harus positif dan tidak melebihi saldo invoice.');
            }
            $n = CreditNote::lockForUpdate()->count() + 1;
            $cn = CreditNote::create(['number' => 'CN/'.now()->format('Y').'/'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'invoice_id' => $inv->id, 'amount' => Money::str($c), 'reason' => $reason, 'issued_by' => $actor->id]);
            $inv->credit_amount = Money::str(Money::cents($inv->credit_amount) + $c);
            $this->refreshStatus($inv);
            AuditLog::record('credit_note', $inv, null, ['nomor' => $cn->number, 'nilai' => $cn->amount, 'alasan' => $reason], $actor);
            return $cn;
        });
    }

    private function refreshStatus(Invoice $inv): void
    {
        $bal = self::balanceCents($inv);
        if ($bal <= 0) {
            $inv->status = 'paid';
        } elseif (Money::cents($inv->paid_amount) > 0) {
            $inv->status = $inv->due_at && $inv->due_at->lt(now()->startOfDay()) ? 'overdue' : 'partially_paid';
        } elseif ($inv->due_at && $inv->due_at->lt(now()->startOfDay())) {
            $inv->status = 'overdue';
        }
        $inv->save();
    }

    public function record(array $d, ?User $actor): Payment
    {
        if (Payment::where('external_ref', $d['external_ref'])->exists()) {
            throw new HttpException(409, 'Referensi pembayaran sudah tercatat.');
        }
        $p = Payment::create([
            'external_ref' => $d['external_ref'], 'method' => $d['method'], 'amount' => Money::str(Money::cents($d['amount'])), 'paid_at' => $d['paid_at'],
            'payer_name' => $d['payer_name'] ?? null, 'proof_path' => $d['proof_path'] ?? null, 'proof_name' => $d['proof_name'] ?? null,
            'status' => 'pending', 'recorded_by' => $actor?->id,
        ]);
        AuditLog::record('pembayaran_dicatat', $p, null, $p->only(['external_ref', 'method', 'amount']), $actor);
        return $p;
    }

    /**
     * BIL-04: verifikasi + alokasi + aktivasi dalam satu transaksi (atomik).
     * $allocs = [invoice_id => amount]
     */
    public function verifyAndAllocate(Payment $p, array $allocs, ?User $actor): Payment
    {
        return DB::transaction(function () use ($p, $allocs, $actor) {
            $p = Payment::lockForUpdate()->findOrFail($p->id);
            if ($p->status === 'rejected') {
                abort(422, 'Pembayaran sudah ditolak.');
            }
            $already = (int) PaymentAllocation::where('payment_id', $p->id)->get()->sum(fn ($a) => Money::cents($a->amount));
            $avail = Money::cents($p->amount) - $already;
            $want = 0;
            foreach ($allocs as $amt) {
                $want += Money::cents($amt);
            }
            if ($want <= 0 || $want > $avail) {
                abort(422, 'Jumlah alokasi melebihi sisa pembayaran ('.Money::idr($avail).').');
            }
            ksort($allocs);
            foreach ($allocs as $invId => $amt) {
                $inv = Invoice::lockForUpdate()->findOrFail($invId);
                if (! in_array($inv->status, ['issued', 'partially_paid', 'overdue'], true)) {
                    abort(422, "Invoice {$inv->number} tidak menerima pembayaran (status ".self::STATUSES[$inv->status].').');
                }
                $c = Money::cents($amt);
                if ($c > self::balanceCents($inv)) {
                    abort(422, "Alokasi melebihi saldo invoice {$inv->number}.");
                }
                PaymentAllocation::create(['payment_id' => $p->id, 'invoice_id' => $inv->id, 'amount' => Money::str($c), 'actor_id' => $actor?->id]);
                $inv->paid_amount = Money::str(Money::cents($inv->paid_amount) + $c);
                $this->refreshStatus($inv);
                AuditLog::record('alokasi_pembayaran', $inv, null, ['pembayaran' => $p->external_ref, 'nilai' => Money::str($c), 'status' => $inv->status], $actor);
                if ($inv->status === 'paid' && $inv->membership_id) {
                    $m = Membership::lockForUpdate()->find($inv->membership_id);
                    if ($m && in_array($m->status, ['pending', 'trial'], true)) {
                        app(Memberships::class)->activate($m, $actor, null, true);
                    }
                }
            }
            if ($p->status !== 'verified') {
                $p->forceFill(['status' => 'verified', 'verified_by' => $actor?->id, 'verified_at' => now()])->save();
            }
            return $p->fresh('allocations');
        });
    }

    public function reject(Payment $p, string $reason, User $actor): Payment
    {
        if ($p->status !== 'pending' || $p->allocations()->exists()) {
            abort(422, 'Hanya pembayaran menunggu tanpa alokasi yang dapat ditolak.');
        }
        $p->forceFill(['status' => 'rejected', 'reject_reason' => $reason, 'verified_by' => $actor->id, 'verified_at' => now()])->save();
        AuditLog::record('pembayaran_ditolak', $p, null, ['alasan' => $reason], $actor);
        return $p;
    }

    /**
     * BIL-05: webhook gateway diverifikasi signature (HMAC-SHA256 body), idempoten per event_id, direkonsiliasi.
     * Status dari browser tidak pernah dipercaya; hanya webhook terverifikasi yang mengubah data.
     */
    public function webhook(string $provider, string $raw, ?string $signature): array
    {
        $secret = (string) config('hub.payment_webhook_secret');
        $ok = $secret !== '' && $signature && hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($signature));
        $d = json_decode($raw, true);
        if (! is_array($d) || empty($d['event_id'])) {
            throw new HttpException(422, 'Payload webhook tidak valid.');
        }
        if (! $ok) {
            AuditLog::record('webhook_signature_gagal', ['Webhook', $provider], null, ['event_id' => $d['event_id']], null);
            throw new HttpException(401, 'Signature webhook tidak valid.');
        }
        return DB::transaction(function () use ($provider, $d) {
            $rec = WebhookReceipt::where('provider', $provider)->where('event_id', $d['event_id'])->lockForUpdate()->first();
            if ($rec) {
                return ['result' => 'duplicate', 'first_result' => $rec->result];
            }
            $rec = WebhookReceipt::create(['provider' => $provider, 'event_id' => $d['event_id'], 'signature_ok' => true, 'payload' => $d]);
            $result = 'diabaikan';
            if (($d['status'] ?? '') === 'paid' && ! empty($d['invoice_number']) && ! empty($d['transaction_id'])) {
                $inv = Invoice::where('number', $d['invoice_number'])->first();
                if (! $inv) {
                    $result = 'invoice_tidak_ditemukan';
                } elseif (Payment::where('external_ref', $provider.':'.$d['transaction_id'])->exists()) {
                    $result = 'transaksi_sudah_tercatat';
                } else {
                    $amt = Money::cents((string) $d['amount']);
                    $p = $this->record(['external_ref' => $provider.':'.$d['transaction_id'], 'method' => 'gateway', 'amount' => Money::str($amt), 'paid_at' => $d['paid_at'] ?? now(), 'payer_name' => $d['payer_name'] ?? null], null);
                    $alloc = min($amt, max(0, self::balanceCents($inv)));
                    if ($alloc > 0) {
                        $this->verifyAndAllocate($p, [$inv->id => Money::str($alloc)], null);
                        $result = 'dialokasikan';
                    } else {
                        $result = 'kelebihan_bayar_perlu_tinjauan';
                    }
                }
            }
            $rec->forceFill(['result' => $result, 'processed_at' => now()])->save();
            return ['result' => $result];
        });
    }

    public function markOverdue(): int
    {
        return Invoice::whereIn('status', ['issued', 'partially_paid'])->where('due_at', '<', now()->toDateString())->update(['status' => 'overdue']);
    }
}
