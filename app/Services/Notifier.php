<?php

namespace App\Services;

use App\Models\Communication;
use App\Models\InboxNotification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** CRM-05: notifikasi in-app dan email. Pesan pemasaran tidak dikirim ke pengguna yang opt-out. WhatsApp = P1. */
class Notifier
{
    public static function send(?User $u, string $title, string $body, ?string $link = null, string $purpose = 'layanan', bool $email = true, ?int $taskId = null): void
    {
        if (! $u) {
            return;
        }
        if ($purpose === 'pemasaran' && $u->marketing_opt_out) {
            Communication::create(['user_id' => $u->id, 'channel' => 'in_app', 'purpose' => $purpose, 'subject' => $title, 'status' => 'dilewati_optout', 'sent_at' => now(), 'task_id' => $taskId]);
            return;
        }
        InboxNotification::create(['user_id' => $u->id, 'title' => $title, 'body' => $body, 'link' => $link, 'purpose' => $purpose]);
        Communication::create(['user_id' => $u->id, 'channel' => 'in_app', 'purpose' => $purpose, 'subject' => $title, 'status' => 'terkirim', 'sent_at' => now(), 'task_id' => $taskId]);
        if ($email && $u->email) {
            try {
                Mail::raw($body."\n\n".($link ? url($link) : '')."\n\nPluto Edukasi", fn ($m) => $m->to($u->email)->subject($title));
                Communication::create(['user_id' => $u->id, 'channel' => 'email', 'purpose' => $purpose, 'subject' => $title, 'status' => 'terkirim', 'sent_at' => now(), 'task_id' => $taskId]);
            } catch (\Throwable $e) {
                Log::warning('Email gagal: '.$e->getMessage());
                Communication::create(['user_id' => $u->id, 'channel' => 'email', 'purpose' => $purpose, 'subject' => $title, 'status' => 'gagal', 'sent_at' => now(), 'task_id' => $taskId]);
            }
        }
    }
}
