<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use LogicException;

/** SEC-05: audit append-only, nilai rahasia/sensitif diredaksi. */
class AuditLog extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'audit_logs';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['before' => 'array', 'after' => 'array', 'occurred_at' => 'datetime'];

    public const SENSITIVE = ['password', 'password_hash', 'mfa_secret', 'token', 'token_hash', 'credential_hash', 'credential', 'secret', 'code_hash', 'otp', 'remember_token', 'nip', 'nuptk', 'phone', 'ip'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Audit log bersifat append-only.'));
    }

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }

    public static function redact($data)
    {
        if (! is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            $out[$k] = (is_string($k) && in_array(strtolower($k), self::SENSITIVE, true)) ? '[disensor]' : (is_array($v) ? self::redact($v) : $v);
        }
        return $out;
    }

    public static function record(string $action, $entity = null, ?array $before = null, ?array $after = null, ?User $actor = null): self
    {
        $type = null; $id = null;
        if ($entity instanceof Model) {
            $type = class_basename($entity);
            $id = (string) $entity->getKey();
        } elseif (is_array($entity)) {
            [$type, $id] = [$entity[0] ?? null, isset($entity[1]) ? (string) $entity[1] : null];
        }
        $req = request();
        return static::create([
            'actor_id' => ($actor ?? Auth::user())?->id,
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'before' => $before === null ? null : self::redact($before),
            'after' => $after === null ? null : self::redact($after),
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
            'ip' => $req?->ip(),
            'occurred_at' => now(),
        ]);
    }
}
