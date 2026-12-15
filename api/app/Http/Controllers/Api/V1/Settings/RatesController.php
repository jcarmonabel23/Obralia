<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Services\Auth\AuthLog;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Monedas y tasas VES/USD (BCV y paralela). Las tasas son comunes a todas las empresas.
 * Manual: add_new la registra como PENDIENTE; approve la aprueba (un usuario distinto); configure consulta las fuentes.
 */
class RatesController extends Controller
{
    public function __construct(private RateService $rates) {}

    public function currencies(): JsonResponse
    {
        return response()->json(['data' => DB::table('currencies')->where('is_active', true)->orderBy('order_list')->get()]);
    }

    /** Tasas vigentes (cualquier usuario autenticado: se muestran en la cabecera). */
    public function latest(): JsonResponse
    {
        return response()->json(['data' => $this->rates->latest(), 'today' => now()->toDateString()]);
    }

    public function index(Request $request): JsonResponse
    {
        $q = ExchangeRate::query()
            ->leftJoin('users as c', 'c.id', '=', 'exchange_rates.created_by')
            ->leftJoin('users as a', 'a.id', '=', 'exchange_rates.approved_by')
            ->select('exchange_rates.*', 'c.name as created_by_name', 'a.name as approved_by_name');
        if ($request->filled('type')) {
            $q->where('rate_type', $request->input('type'));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }
        if ($request->filled('from')) {
            $q->where('rate_date', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $q->where('rate_date', '<=', $request->input('to'));
        }
        $page = $q->orderByDesc('rate_date')->orderBy('rate_type')->orderByDesc('exchange_rates.created_at')
            ->paginate(min((int) $request->input('perPage', 50), 500));

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => [
                'id' => $r->id, 'date' => $r->rate_date->toDateString(), 'type' => $r->rate_type, 'rate' => $r->rate,
                'source' => $r->source, 'status' => $r->status, 'notes' => $r->notes,
                'createdBy' => $r->created_by_name, 'createdById' => $r->created_by, 'approvedBy' => $r->approved_by_name,
                'approvedAt' => $r->approved_at?->toIso8601String(), 'createdAt' => $r->created_at->toIso8601String(),
            ]),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addDays(7)->toDateString()],
            'type' => ['required', Rule::in(['BCV', 'PARALLEL'])],
            'rate' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);
        $r = ExchangeRate::create([
            'rate_date' => $data['date'], 'rate_type' => $data['type'], 'rate' => $data['rate'], 'source' => 'MANUAL',
            'status' => 'PENDING', 'notes' => $data['notes'] ?? null, 'created_by' => app(RequestContext::class)->userId(),
        ]);

        return response()->json(['data' => $r], 201);
    }

    public function approve(string $id): JsonResponse
    {
        $ctx = app(RequestContext::class);

        return DB::transaction(function () use ($id, $ctx) {
            $r = ExchangeRate::lockForUpdate()->findOrFail($id);
            if ($r->status !== 'PENDING') {
                throw ApiException::conflict('NOT_PENDING', 'La tasa no está pendiente.');
            }
            if ($r->created_by === $ctx->userId()) {
                throw ApiException::forbidden('Quien registra una tasa no puede aprobarla.', 'SEGREGATION_OF_DUTIES');
            }
            ExchangeRate::where('rate_date', $r->rate_date)->where('rate_type', $r->rate_type)->where('status', 'APPROVED')
                ->update(['status' => 'REJECTED', 'notes' => DB::raw("coalesce(notes,'') || ' [reemplazada por tasa manual]'"), 'updated_at' => now()]);
            $r->fill(['status' => 'APPROVED', 'approved_by' => $ctx->userId(), 'approved_at' => now()])->save();
            AuthLog::record('RATE_APPROVED', $ctx->userId(), null, ['rate_id' => $r->id, 'rate' => $r->rate, 'type' => $r->rate_type]);

            return response()->json(['data' => $r]);
        });
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $r = ExchangeRate::findOrFail($id);
        if ($r->status !== 'PENDING') {
            throw ApiException::conflict('NOT_PENDING', 'La tasa no está pendiente.');
        }
        $r->fill(['status' => 'REJECTED', 'approved_by' => app(RequestContext::class)->userId(), 'approved_at' => now(),
            'notes' => trim(($r->notes ?? '').' '.$request->input('reason', ''))])->save();

        return response()->json(['data' => $r]);
    }

    public function fetch(): JsonResponse
    {
        $res = $this->rates->fetchAll();

        return response()->json($res + ['latest' => $this->rates->latest()]);
    }

    public function runs(): JsonResponse
    {
        return response()->json(['data' => DB::table('rate_fetch_runs')->orderByDesc('id')->limit(50)->get()]);
    }

    public function convert(Request $request): JsonResponse
    {
        $d = $request->validate([
            'amount' => ['required', 'numeric'],
            'from' => ['required', Rule::in(['USD', 'VES'])],
            'to' => ['required', Rule::in(['USD', 'VES'])],
            'type' => ['sometimes', Rule::in(['BCV', 'PARALLEL'])],
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->rates->convert((string) $d['amount'], $d['from'], $d['to'], $d['type'] ?? 'BCV', $d['date'] ?? null));
    }
}
