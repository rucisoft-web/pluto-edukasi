<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\CmsPost;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSurvey;
use Carbon\CarbonInterface;

/** Laporan kegiatan workshop: angka capaian agregat dan kerangka tulisan untuk CMS. */
class WorkshopReport
{
    /** Status workshop yang layak dilaporkan ke publik. */
    public const REPORTABLE = ['berlangsung', 'selesai', 'dievaluasi'];

    /** Angka capaian agregat (tanpa data pribadi peserta). */
    public static function stats(Workshop $w): array
    {
        $attended = WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', ['attended', 'completed']);
        $pids = WorkshopParticipant::where('workshop_id', $w->id)->pluck('id');
        $survey = WorkshopSurvey::whereIn('participant_id', $pids);
        $avg = (clone $survey)->avg('overall');
        return [
            'peserta' => (clone $attended)->count(),
            'sekolah' => (clone $attended)->whereNotNull('school_id')->distinct()->count('school_id'),
            'lulus' => WorkshopParticipant::where('workshop_id', $w->id)->where('status', 'completed')->count(),
            'sertifikat' => Certificate::whereIn('participant_id', $pids)->whereNull('revoked_at')->count(),
            'jp' => (int) $w->jp,
            'kepuasan' => $avg ? round((float) $avg, 1) : null,
            'responden' => (clone $survey)->count(),
        ];
    }

    /** Ringkasan workshop untuk kotak info di situs dan CMS. */
    public static function summary(Workshop $w): array
    {
        $w->loadMissing('region.parent', 'organizer:id,name', 'program:id,name');
        $tz = $w->timezone ?: config('app.timezone');
        return [
            'id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'status' => $w->status,
            'program' => $w->program?->name, 'venue' => $w->venue_name, 'organizer' => $w->organizer?->name,
            'region' => $w->region?->name, 'area' => self::area($w),
            'start_at' => $w->start_at, 'end_at' => $w->end_at,
            'dates' => self::dates($w->start_at->copy()->setTimezone($tz), $w->end_at->copy()->setTimezone($tz)),
            'method' => $w->method, 'jp' => (int) $w->jp,
        ];
    }

    /** "Kec. Soreang, Kabupaten Bandung" */
    public static function area(Workshop $w): ?string
    {
        $r = $w->region;
        if (! $r) {
            return null;
        }
        $name = ($r->type === 'kecamatan' ? 'Kec. ' : '').$r->name;
        return $r->parent ? $name.', '.$r->parent->name : $name;
    }

    /** "4–6 Agustus 2026" atau "30 September – 2 Oktober 2026". */
    public static function dates(CarbonInterface $a, CarbonInterface $b): string
    {
        $a = $a->locale('id'); $b = $b->locale('id');
        if ($a->isSameDay($b)) {
            return $a->translatedFormat('j F Y');
        }
        if ($a->isSameMonth($b)) {
            return $a->format('j').'–'.$b->translatedFormat('j F Y');
        }
        if ($a->isSameYear($b)) {
            return $a->translatedFormat('j F').' – '.$b->translatedFormat('j F Y');
        }
        return $a->translatedFormat('j F Y').' – '.$b->translatedFormat('j F Y');
    }

    /** Kerangka laporan baru: judul, slug, ringkasan, dan isi Markdown dari data workshop. Penulis tinggal melengkapi. */
    public static function draft(Workshop $w): array
    {
        $s = self::summary($w);
        $st = self::stats($w);
        $where = $s['venue'] ? ' di '.$s['venue'] : '';
        $title = 'Laporan '.$w->name;
        $lead = $w->name.' berlangsung '.$s['dates'].$where.'.'
            .($st['peserta'] ? ' Sebanyak '.$st['peserta'].' guru dari '.$st['sekolah'].' sekolah mengikuti '.$st['jp'].' JP pelatihan.' : '');
        $sessions = $w->sessions()->get(['title', 'jp'])->map(fn ($x) => '- '.$x->title.' ('.$x->jp.' JP)')->implode("\n");
        $days = $w->start_at->copy()->startOfDay()->diffInDays($w->end_at->copy()->startOfDay()) + 1;
        $intro = 'Kegiatan '.($s['program'] ? 'bagian dari program '.$s['program'].' ' : '').'ini berlangsung selama '.$days.' hari'
            .($s['organizer'] ? ' dengan dukungan '.$s['organizer'].' sebagai pelaksana' : '').'.'
            .($s['area'] ? ' Peserta adalah guru dari sekolah-sekolah di sekitar '.$s['area'].'.' : '');
        $body = "## Ringkasan kegiatan\n\n".$intro."\n\n"
            .($sessions ? "## Rangkaian sesi\n\n".$sessions."\n\n" : '')
            ."## Hasil dan capaian\n\n"
            .($st['lulus'] ? '- '.$st['lulus'].' guru memenuhi syarat kelulusan dan menerima sertifikat yang dapat diverifikasi di [halaman verifikasi](/verifikasi).'."\n" : '- (lengkapi capaian kegiatan)'."\n")
            .($st['kepuasan'] ? '- Rata-rata kepuasan peserta '.str_replace('.', ',', (string) $st['kepuasan']).' dari 5 ('.$st['responden'].' responden).'."\n" : '')
            ."\n## Cerita dari peserta\n\n> (kutipan peserta)\n\n## Tindak lanjut\n\n(rencana pendampingan di sekolah)\n";
        return [
            'title' => $title, 'slug' => \App\Services\Cms::slug($title), 'excerpt' => $lead, 'body' => $body,
            'workshop_id' => $w->id, 'show_stats' => true,
        ];
    }

    /** Laporan yang sudah ada untuk satu workshop (untuk halaman detail workshop di /app). */
    public static function postsFor(Workshop $w)
    {
        return CmsPost::with('cover')->reports()->where('workshop_id', $w->id)->orderByDesc('id')->get()
            ->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'status' => $p->status, 'live' => $p->isLive(), 'published_at' => $p->published_at,
                'photos' => $p->galleryCount(), 'cover' => $p->cover?->url, 'public_url' => $p->publicUrl()]);
    }
}
