<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Auditoría de datos (empresa activa) y de accesos (miembros de la empresa; todo para la plataforma). */
class AuditController extends Controller
{
    public function data(Request $request): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $q = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.*', 'u.name as user_name', 'u.email as user_email');
        if (! $ctx->isPlatformAdmin() || ! $request->boolean('allCompanies')) {
            $q->where('a.company_id', $ctx->companyId());
        }
        foreach (['table_name', 'action', 'record_id', 'user_id'] as $f) {
            if ($request->filled($f)) {
                $q->where("a.{$f}", $request->input($f));
            }
        }
        if ($request->filled('from')) {
            $q->where('a.created_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('a.created_at', '<=', $request->date('to')->endOfDay());
        }
        $page = $q->orderByDesc('a.id')->paginate(min((int) $request->input('perPage', 50), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => [
                'id' => $r->id, 'table' => $r->table_name, 'recordId' => $r->record_id, 'action' => $r->action,
                'user' => $r->user_name ? "{$r->user_name} <{$r->user_email}>" : null,
                'old' => json_decode($r->old_data ?? 'null'), 'new' => json_decode($r->new_data ?? 'null'),
                'traceId' => $r->trace_id, 'createdAt' => $r->created_at,
            ]),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage()],
            'tables' => DB::table('audit_logs')->when(! $ctx->isPlatformAdmin(), fn ($w) => $w->where('company_id', $ctx->companyId()))
                ->distinct()->orderBy('table_name')->pluck('table_name'),
        ]);
    }

    public function access(Request $request): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $q = DB::table('auth_histories as h')->leftJoin('users as u', 'u.id', '=', 'h.user_id')->select('h.*', 'u.name as user_name');
        if (! $ctx->isPlatformAdmin()) {
            $q->whereIn('h.user_id', DB::table('user_companies')->where('company_id', $ctx->companyId())->select('user_id'));
        }
        if ($request->filled('event')) {
            $q->where('h.event', $request->input('event'));
        }
        if ($request->filled('q')) {
            $like = '%'.ltrim((string) $request->input('q'), '*').'%';
            $q->where(fn ($w) => $w->where('h.email', 'ILIKE', $like)->orWhere('u.name', 'ILIKE', $like)->orWhere('h.ip', 'ILIKE', $like));
        }
        $page = $q->orderByDesc('h.id')->paginate(min((int) $request->input('perPage', 50), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => [
                'id' => $r->id, 'event' => $r->event, 'user' => $r->user_name, 'email' => $r->email, 'ip' => $r->ip,
                'userAgent' => $r->user_agent, 'details' => json_decode($r->details ?? '{}'), 'createdAt' => $r->created_at,
            ]),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage()],
        ]);
    }
}
