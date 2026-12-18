<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Scope;
use App\Support\Perm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    protected function me(): User
    {
        return Auth::user();
    }

    protected function scope(): Scope
    {
        return Scope::for($this->me());
    }

    protected function can(string $ability): void
    {
        Perm::authorize($this->me(), $ability);
    }

    /** Pagination dengan envelope {data, meta}. */
    protected function page($query, Request $r, ?callable $map = null, int $default = 25): array
    {
        $per = min(200, max(1, (int) $r->query('per_page', $default)));
        $p = $query->paginate($per);
        $items = $map ? collect($p->items())->map($map)->values() : $p->items();
        return ['data' => $items, 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'per_page' => $per, 'last_page' => $p->lastPage()]];
    }
}
