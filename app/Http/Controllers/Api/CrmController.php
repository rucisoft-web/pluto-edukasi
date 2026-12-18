<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\FollowUpTask;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Crm;
use App\Support\Perm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CrmController extends Controller
{
    public function __construct(private Crm $crm) {}

    public function alerts(Request $r)
    {
        $this->can('crm.view');
        $q = Alert::with('school:id,name,npsn');
        $q->whereIn('status', explode(',', $r->query('status', 'baru,perlu_evaluasi')));
        if ($r->filled('rule')) {
            $q->where('rule', $r->query('rule'));
        }
        $res = $this->page($q->orderByDesc('level')->orderByDesc('id'), $r);
        $uids = collect($res['data'])->where('object_type', 'user')->pluck('object_id')->unique();
        $names = User::whereIn('id', $uids)->pluck('name', 'id');
        $res['data'] = collect($res['data'])->map(fn ($a) => $a->toArray() + ['object_name' => $a->object_type === 'user' ? ($names[$a->object_id] ?? '-') : ($a->details['perangkat'] ?? '-')]);
        $res['rules'] = Alert::whereIn('status', ['baru', 'perlu_evaluasi'])->groupBy('rule')->selectRaw('rule, COUNT(*) n')->pluck('n', 'rule');
        return $res;
    }

    public function validateAlert(Request $r, int $id)
    {
        $this->can('crm.edit');
        $d = $r->validate(['valid' => 'required|boolean', 'note' => 'required|min:5|max:500']);
        return $this->crm->validateAlert(Alert::findOrFail($id), $d['valid'], $d['note'], $this->me());
    }

    public function evaluate()
    {
        $this->can('crm.edit');
        return $this->crm->evaluate();
    }

    public function tasks(Request $r)
    {
        $u = $this->me();
        $q = FollowUpTask::with('school:id,name', 'assignee:id,name', 'alert:id,rule');
        if ($r->query('mine') || ! Perm::can($u, 'crm.view')) {
            $q->where('assigned_to', $u->id);
        }
        if ($r->filled('status')) {
            $q->whereIn('status', explode(',', $r->query('status')));
        }
        return $this->page($q->orderByRaw("CASE status WHEN 'closed' THEN 2 WHEN 'resolved' THEN 1 ELSE 0 END")->orderBy('due_at'), $r);
    }

    public function task(int $id)
    {
        $u = $this->me();
        $t = FollowUpTask::with('school:id,name,npsn', 'assignee:id,name', 'alert', 'logs.actor:id,name')->findOrFail($id);
        if (! Perm::can($u, 'crm.view') && $t->assigned_to !== $u->id) {
            abort(403);
        }
        return $t;
    }

    public function createTask(Request $r)
    {
        $this->can('crm.edit');
        $d = $r->validate(['alert_id' => 'nullable|exists:alerts,id', 'title' => 'required|max:200', 'category' => 'nullable|max:40', 'school_id' => 'nullable|exists:schools,id',
            'assigned_to' => 'nullable|exists:users,id', 'due_at' => 'nullable|date', 'priority' => 'nullable|in:tinggi,sedang,rendah']);
        return $this->crm->createTask($d, $this->me(), $this->scope());
    }

    public function moveTask(Request $r, int $id)
    {
        $d = $r->validate(['to' => 'required|string', 'note' => 'nullable|max:1000', 'evidence' => 'nullable|max:2000', 'result' => 'nullable|max:2000', 'assigned_to' => 'nullable|exists:users,id']);
        return $this->crm->moveTask(FollowUpTask::findOrFail($id), $d['to'], $d['note'] ?? null, $d['evidence'] ?? null, $d['result'] ?? null, $this->me(), $d['assigned_to'] ?? null);
    }

    public function assignees(Request $r)
    {
        $this->can('crm.view');
        $q = User::whereIn('kind', ['internal', 'pemerintah'])->where('status', 'aktif');
        $users = $q->orderBy('kind')->orderBy('name')->get();
        if ($r->filled('school_id')) {
            $users = $users->filter(fn ($u) => \App\Services\Scope::for($u)->canSchool($r->integer('school_id'), $u->isGov() ? 'followup' : 'aggregate'));
        }
        return ['data' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'label' => $u->roleLabel()])->values()];
    }

    // ---------------------------------------------------------------- Tiket (CRM-06)
    public function tickets(Request $r)
    {
        $u = $this->me();
        $q = SupportTicket::with('user:id,name,email', 'assignee:id,name');
        if (! Perm::can($u, 'support.view')) {
            $q->where('user_id', $u->id);
        }
        if ($r->filled('status')) {
            $q->whereIn('status', explode(',', $r->query('status')));
        }
        return $this->page($q->orderByRaw("CASE WHEN status IN ('resolved','closed') THEN 1 ELSE 0 END")->orderBy('sla_due_at'), $r, fn ($t) => $t->toArray() + ['sla_breached' => ! in_array($t->status, ['resolved', 'closed']) && $t->sla_due_at->isPast()]);
    }

    public function ticket(int $id)
    {
        $u = $this->me();
        $t = SupportTicket::with('user:id,name,email', 'assignee:id,name', 'messages.author:id,name')->findOrFail($id);
        $staff = Perm::can($u, 'support.view');
        if (! $staff && $t->user_id !== $u->id) {
            abort(403);
        }
        $arr = $t->toArray();
        $arr['messages'] = $t->messages->filter(fn ($m) => $staff || ! $m->internal)->values();
        return $arr;
    }

    public function openTicket(Request $r)
    {
        $d = $r->validate(['category' => 'required|in:akses,materi,perangkat,billing,koreksi_data,workshop,lainnya', 'subject' => 'required|max:200', 'body' => 'required|max:5000', 'priority' => 'nullable|in:tinggi,sedang,rendah',
            'attachment' => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png', 'user_id' => 'nullable|exists:users,id']);
        if ($r->hasFile('attachment')) {
            $d['attachment_path'] = $r->file('attachment')->store('private/tickets', 'local');
            $d['attachment_name'] = $r->file('attachment')->getClientOriginalName();
        }
        if (! empty($d['user_id']) && ! Perm::can($this->me(), 'support.edit')) {
            unset($d['user_id']);
        }
        unset($d['attachment']);
        return $this->crm->openTicket($d, $this->me());
    }

    public function replyTicket(Request $r, int $id)
    {
        $u = $this->me();
        $t = SupportTicket::findOrFail($id);
        $staff = Perm::can($u, 'support.edit');
        if (! $staff && $t->user_id !== $u->id) {
            abort(403);
        }
        $d = $r->validate(['body' => 'required|max:5000', 'internal' => 'boolean', 'status' => 'nullable|in:open,in_progress,waiting,resolved,closed', 'assigned_to' => 'nullable|exists:users,id', 'attachment' => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png']);
        $m = new TicketMessage(['ticket_id' => $t->id, 'author_id' => $u->id, 'body' => $d['body'], 'internal' => $staff && ($d['internal'] ?? false)]);
        if ($r->hasFile('attachment')) {
            $m->attachment_path = $r->file('attachment')->store('private/tickets', 'local');
            $m->attachment_name = $r->file('attachment')->getClientOriginalName();
        }
        $m->save();
        $before = $t->only(['status', 'assigned_to']);
        if ($staff) {
            if (! empty($d['status'])) {
                $t->status = $d['status'];
                if (in_array($d['status'], ['resolved', 'closed'])) {
                    $t->resolved_at = $t->resolved_at ?? now();
                }
            }
            if (! empty($d['assigned_to'])) {
                $t->assigned_to = $d['assigned_to'];
            }
            if ($t->status === 'open' && ! empty($t->assigned_to)) {
                $t->status = 'in_progress';
            }
            if (! $m->internal && $t->user) {
                \App\Services\Notifier::send($t->user, 'Balasan tiket '.$t->number, mb_substr($d['body'], 0, 300), '/app/dukungan/'.$t->id);
            }
        } elseif (in_array($t->status, ['waiting', 'resolved'])) {
            $t->status = 'open';
        }
        $t->save();
        AuditLog::record('tiket_balasan', $t, $before, $t->only(['status', 'assigned_to']), $u);
        return $m;
    }

    public function attachment(int $id, int $mid)
    {
        $u = $this->me();
        $t = SupportTicket::findOrFail($id);
        $m = TicketMessage::where('ticket_id', $t->id)->findOrFail($mid);
        $staff = Perm::can($u, 'support.view');
        if ((! $staff && $t->user_id !== $u->id) || (! $staff && $m->internal)) {
            abort(403);
        }
        abort_unless($m->attachment_path && Storage::disk('local')->exists($m->attachment_path), 404);
        AuditLog::record('unduh_lampiran_tiket', $t, null, ['pesan' => $m->id], $u);
        return Storage::disk('local')->download($m->attachment_path, $m->attachment_name);
    }
}
