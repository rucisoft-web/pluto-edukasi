<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Certificate;
use App\Models\FollowUpTask;
use App\Models\LearningContent;
use App\Models\PracticeTask;
use App\Models\SupportTicket;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Models\WorkshopSurvey;
use App\Services\Analytics;
use App\Services\Attendance;
use App\Services\Memberships;
use App\Services\Workshops;
use Illuminate\Http\Request;

/** REG-06 Portal guru (riwayat workshop, jadwal, tugas, sertifikat, status akses) dan portal Event Organizer (logistik & rooming list). */
class PortalController extends Controller
{
    public function teacherHome()
    {
        $u = $this->me();
        abort_unless($u->isTeacher(), 403);
        $parts = WorkshopParticipant::with('workshop.organizer:id,name', 'school:id,name', 'certificate')->where('user_id', $u->id)->latest('id')->get();
        $att = app(Attendance::class);
        return [
            'school' => $u->schoolAt()?->only(['id', 'name', 'npsn']),
            'workshops' => $parts->map(fn ($p) => [
                'id' => $p->id, 'status' => $p->status, 'waitlist_no' => $p->waitlist_no, 'status_reason' => $p->status_reason,
                'workshop' => $p->workshop->only(['id', 'code', 'name', 'start_at', 'end_at', 'timezone', 'jp', 'status']) + ['venue' => $p->workshop->venue_name],
                'sessions' => in_array($p->status, Workshops::SEATED, true) ? WorkshopSession::where('workshop_id', $p->workshop_id)->orderBy('starts_at')->get(['id', 'title', 'starts_at', 'ends_at', 'jp', 'room'])
                    ->map(fn ($s) => $s->toArray() + ['attended' => \App\Models\WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $s->id)->value('status')]) : [],
                'eval' => in_array($p->status, Workshops::SEATED, true) && in_array($p->workshop->status, ['berlangsung', 'selesai', 'dievaluasi']) ? $att->evaluate($p) : null,
                'assessments' => Assessment::where('participant_id', $p->id)->orderBy('type')->orderBy('attempt')->get(['type', 'attempt', 'score', 'form_version', 'taken_at']),
                'tasks' => PracticeTask::where('participant_id', $p->id)->get(['id', 'title', 'content_uuid', 'status', 'score', 'notes', 'revision']),
                'certificate' => $p->certificate ? ['id' => $p->certificate->id, 'serial' => $p->certificate->serial, 'issued_at' => $p->certificate->issued_at, 'revoked' => (bool) $p->certificate->revoked_at, 'verify_url' => url('/verifikasi/'.$p->certificate->verify_code)] : null,
                'survey_done' => WorkshopSurvey::where('participant_id', $p->id)->exists(),
            ]),
            'access' => app(Memberships::class)->entitlements($u),
            'activity' => Analytics::classify([$u->id])[$u->id] ?? null,
            'contents' => LearningContent::where('creator_id', $u->id)->orderByDesc('source_created_at')->limit(20)->get(['id', 'uuid', 'title', 'status', 'subject', 'version_count', 'source_created_at', 'excluded']),
            'tickets' => SupportTicket::where('user_id', $u->id)->latest()->limit(10)->get(['id', 'number', 'subject', 'status', 'category', 'created_at']),
            'links' => ['studio' => config('hub.studio_url'), 'kelas' => config('hub.kelas_url'), 'marketplace' => config('hub.marketplace_url')],
        ];
    }

    public function submitSurvey(Request $r, int $pid)
    {
        $u = $this->me();
        $p = WorkshopParticipant::where('user_id', $u->id)->whereIn('status', Workshops::SEATED)->findOrFail($pid);
        if (! in_array($p->workshop->status, ['berlangsung', 'selesai', 'dievaluasi'], true)) {
            abort(422, 'Survei dibuka setelah workshop dimulai.');
        }
        $d = $r->validate(['overall' => 'required|integer|min:1|max:5', 'material' => 'nullable|integer|min:1|max:5', 'instructor' => 'nullable|integer|min:1|max:5', 'venue' => 'nullable|integer|min:1|max:5', 'obstacles' => 'nullable|max:2000', 'suggestion' => 'nullable|max:2000']);
        return WorkshopSurvey::updateOrCreate(['participant_id' => $p->id], $d);
    }

    public function submitTask(Request $r, int $pid)
    {
        $u = $this->me();
        $p = WorkshopParticipant::where('user_id', $u->id)->whereIn('status', Workshops::SEATED)->findOrFail($pid);
        $d = $r->validate(['content_uuid' => 'required|max:64', 'title' => 'required|max:200']);
        $c = LearningContent::where('uuid', $d['content_uuid'])->first();
        if (! $c || $c->creator_id !== $u->id) {
            abort(422, 'Content ID tidak ditemukan di data Studio milik Anda. Pastikan materi sudah tersimpan di Pluto Studio.');
        }
        $t = PracticeTask::where('participant_id', $p->id)->where('content_uuid', $d['content_uuid'])->first();
        if ($t) {
            if ($t->status !== 'revisi') {
                abort(409, 'Materi ini sudah dikumpulkan.');
            }
            $t->forceFill(['status' => 'dikumpulkan', 'title' => $d['title']])->save();
            return $t;
        }
        return PracticeTask::create(['participant_id' => $p->id, 'content_uuid' => $d['content_uuid'], 'title' => $d['title'], 'status' => 'dikumpulkan']);
    }

    public function certificatePdf(int $id)
    {
        $c = Certificate::with('participant')->findOrFail($id);
        $u = $this->me();
        if ($c->participant->user_id !== $u->id && ! \App\Support\Perm::can($u, 'participant.view')) {
            abort(403);
        }
        if ($c->revoked_at) {
            abort(410, 'Sertifikat telah dicabut.');
        }
        $html = view('documents.certificate', ['c' => $c, 'url' => url('/verifikasi/'.$c->verify_code)])->render();
        $o = new \Dompdf\Options;
        $o->set('defaultFont', 'DejaVu Sans');
        $pdf = new \Dompdf\Dompdf($o);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="sertifikat-'.str_replace('/', '-', $c->serial).'.pdf"']);
    }

    /** MEM-08: ekspor daftar materi milik sendiri tetap tersedia walau akses berakhir. */
    public function exportMyContents()
    {
        $u = $this->me();
        $rows = [['Content ID', 'Judul', 'Mapel', 'Status', 'Versi', 'Dibuat']];
        foreach (LearningContent::where('creator_id', $u->id)->orderBy('source_created_at')->get() as $c) {
            $rows[] = [$c->uuid, $c->title, $c->subject, $c->status, $c->version_count, $c->source_created_at->format('d-m-Y')];
        }
        $path = storage_path('app/private/materi-'.$u->id.'-'.\Illuminate\Support\Str::random(6).'.xlsx');
        @mkdir(dirname($path), 0775, true);
        \App\Support\Xlsx::write($path, ['Materi saya' => $rows]);
        return response()->download($path, 'materi-saya.xlsx')->deleteFileAfterSend();
    }

    public function eoWorkshops()
    {
        $u = $this->me();
        abort_unless($u->isEo(), 403);
        return ['organizer' => $u->organization?->name, 'data' => Workshop::where('organizer_id', $u->organization_id)->whereNotIn('status', ['draft', 'batal'])->orderBy('start_at')
            ->withCount(['participants as guests' => fn ($q) => $q->whereIn('status', Workshops::SEATED)])->get(['id', 'code', 'name', 'venue_name', 'start_at', 'end_at', 'timezone', 'status'])];
    }
}
