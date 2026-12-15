<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Catálogo de módulos (plataforma): nombre, orden y puesta en mantenimiento. */
class ModulesController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Module::orderBy('order_list')->get()]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $m = Module::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
            'order_list' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_offline' => ['sometimes', 'boolean'],
            'offline_message' => ['nullable', 'string', 'max:250'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (in_array($m->code, ['ADMIN', 'ADM_MODULES'], true)) {
            unset($data['is_offline'], $data['is_active']); // anti-bloqueo
        }
        $m->fill($data)->save();

        return response()->json(['data' => $m]);
    }
}
