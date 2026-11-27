<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Delegation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Read-only views of the audit trail: all of it for the host, one delegation's own for its leaders. */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'actor' => 'nullable|integer|min:1',
            'action' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/'],
            'delegation' => 'nullable|integer|min:1',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $query = $this->filtered(AuditEvent::query(), $f)
            ->when($f['actor'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($f['delegation'] ?? null, fn ($q, $v) => $q->where('delegation_id', $v));

        return view('audit.index', [
            'events' => $query->with('delegation:id,code')->latest('id')->paginate(50)->withQueryString(),
            'filters' => $f,
            'delegations' => Delegation::orderBy('code')->get(['id', 'code']),
            'actions' => AuditEvent::query()->distinct()->orderBy('action')->pluck('action'),
            'mine' => false,
        ]);
    }

    public function mine(Request $request)
    {
        $own = $request->user()->leaderDelegationIds();
        abort_if($own === [], 403, 'Only a delegation leader sees the delegation audit trail.');

        $f = $request->validate([
            'action' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/'],
            'delegation' => ['nullable', 'integer', Rule::in($own)],
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $query = $this->filtered(AuditEvent::query(), $f)
            ->whereIn('delegation_id', ($f['delegation'] ?? null) ? [(int) $f['delegation']] : $own);

        return view('audit.index', [
            'events' => $query->with('delegation:id,code')->latest('id')->paginate(50)->withQueryString(),
            'filters' => $f,
            'delegations' => Delegation::whereIn('id', $own)->orderBy('code')->get(['id', 'code']),
            'actions' => AuditEvent::query()->whereIn('delegation_id', $own)->distinct()->orderBy('action')->pluck('action'),
            'mine' => true,
        ]);
    }

    private function filtered($query, array $f)
    {
        return $query
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v).'%'))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($v)->endOfDay()));
    }
}
