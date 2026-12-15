<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Controllers\Api\V1\CrudController;
use App\Http\Controllers\Controller;
use App\Models\Input;
use App\Models\InputFamily;
use App\Models\PriceBook;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Listas cortas para selectores (insumos al armar un APU, unidades, familias, bases). */
class LookupsController extends Controller
{
    public function inputs(Request $request): JsonResponse
    {
        $q = Input::query()->where('is_active', true)
            ->when($request->input('price_book_id'), fn ($w, $b) => $w->where('price_book_id', $b))
            ->when($request->input('input_type'), fn ($w, $t) => $w->where('input_type', $t));
        CrudController::applySearch($q, (string) $request->input('q', ''), ['code', 'description']);

        return response()->json(['data' => $q->orderBy('code')->limit(50)->get(['id', 'input_type', 'code', 'description', 'unit_code', 'price', 'currency_code', 'waste_pct', 'depreciation'])]);
    }

    public function catalogs(): JsonResponse
    {
        return response()->json([
            'units' => Unit::where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'families' => InputFamily::where('is_active', true)->orderBy('input_type')->orderBy('code')->get(['id', 'input_type', 'code', 'name']),
            'priceBooks' => PriceBook::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'currency_code', 'is_default']),
        ]);
    }
}
