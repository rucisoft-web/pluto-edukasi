<?php

namespace App\Support;

use App\Models\User;

/** RBAC internal PT SEN (SEC-02). Pemerintah diatur oleh Scope, bukan daftar ini. */
class Perm
{
    public const MAP = [
        'superadmin' => ['*'],
        'program' => ['master.view', 'master.edit', 'workshop.view', 'workshop.edit', 'participant.view', 'participant.edit', 'participant.export', 'gis.view', 'gis.edit', 'content.view', 'activity.view', 'crm.view', 'crm.edit', 'report.view', 'kpi.view', 'membership.view', 'support.view'],
        'finance' => ['master.view', 'workshop.view', 'participant.view', 'membership.view', 'membership.edit', 'billing.view', 'billing.edit', 'finance.internal', 'cost.approve', 'report.view', 'report.finance', 'kpi.view'],
        'support' => ['cms.view', 'cms.inquiry', 'master.view', 'workshop.view', 'participant.view', 'participant.edit', 'membership.view', 'support.view', 'support.edit', 'crm.view', 'crm.edit', 'activity.view', 'content.view', 'gis.view'],
        'content' => ['cms.view', 'cms.edit', 'cms.inquiry', 'workshop.view', 'master.view', 'content.view'],
        'analyst' => ['master.view', 'workshop.view', 'participant.view', 'gis.view', 'content.view', 'activity.view', 'kpi.view', 'report.view', 'crm.view', 'membership.view'],
    ];

    public static function can(?User $u, string $ability): bool
    {
        if (! $u || ! $u->isInternal() || $u->status !== 'aktif') {
            return false;
        }
        $list = self::MAP[$u->role] ?? [];
        return in_array('*', $list, true) || in_array($ability, $list, true);
    }

    public static function list(User $u): array
    {
        if (! $u->isInternal()) {
            return [];
        }
        $list = self::MAP[$u->role] ?? [];
        if (in_array('*', $list, true)) {
            $all = ['admin.users', 'admin.settings', 'audit.view', 'integration.manage'];
            foreach (self::MAP as $l) {
                $all = array_merge($all, $l === ['*'] ? [] : $l);
            }
            return array_values(array_unique($all));
        }
        return $list;
    }

    public static function authorize(?User $u, string $ability): void
    {
        if (! self::can($u, $ability)) {
            abort(403, 'Anda tidak memiliki hak untuk tindakan ini.');
        }
    }
}
