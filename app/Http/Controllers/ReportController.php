<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ReportSnapshot;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** POST laporan → 202 job ID; GET status + signed URL berumur pendek; unduhan diaudit. */
class ReportController extends Controller
{
    public function store(Request $r)
    {
        $d = $r->validate(['type' => 'required|string', 'format' => 'required|in:xlsx,pdf', 'program_id' => 'nullable|exists:programs,id', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $s = app(Reports::class)->request($this->me(), $d['type'], $d['format'], array_intersect_key($d, array_flip(['program_id', 'from', 'to'])));
        return response()->json(['id' => $s->uuid, 'status' => $s->fresh()->status], 202);
    }

    public function index()
    {
        return ['data' => ReportSnapshot::where('user_id', $this->me()->id)->latest()->limit(50)->get()->map(fn ($s) => $this->present($s))];
    }

    public function show(string $id)
    {
        $s = ReportSnapshot::where('uuid', $id)->where('user_id', $this->me()->id)->firstOrFail();
        return $this->present($s);
    }

    private function present(ReportSnapshot $s): array
    {
        return ['id' => $s->uuid, 'type' => $s->type, 'title' => Reports::TYPES[$s->type][0] ?? $s->type, 'format' => $s->format, 'status' => $s->status, 'scope' => $s->scope, 'params' => $s->params,
            'data_version' => $s->data_version, 'created_at' => $s->created_at, 'completed_at' => $s->completed_at, 'error' => $s->status === 'gagal' ? 'Laporan gagal dibuat. Coba lagi.' : null,
            'download_url' => $s->status === 'selesai' ? URL::temporarySignedRoute('report.download', now()->addMinutes(config('hub.signed_url_minutes')), ['id' => $s->uuid]) : null];
    }

    public function download(Request $r, string $id)
    {
        $s = ReportSnapshot::where('uuid', $id)->firstOrFail();
        $u = $r->user();
        if (! $u || $u->id !== $s->user_id) {
            abort(403, 'Tautan unduhan hanya untuk pemohon laporan.');
        }
        abort_unless($s->status === 'selesai' && Storage::disk('local')->exists($s->file_key), 404);
        $s->increment('downloads');
        AuditLog::record('unduh_laporan', $s, null, ['jenis' => $s->type, 'scope' => $s->scope_hash], $u);
        return Storage::disk('local')->download($s->file_key, 'laporan-'.$s->type.'-'.$s->created_at->format('Ymd-His').'.'.$s->format);
    }
}
