<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * CRUD genérico para catálogos. Las subclases definen modelo, reglas y columnas de búsqueda.
 * El aislamiento por empresa lo garantiza RLS; los permisos, el middleware de la ruta.
 *
 * Listado: ?q=texto&page=1&perPage=25&sort=code&dir=asc&<filtro>=valor
 * Búsqueda dinámica: "abc" busca al inicio de código/descripción; "*abc" en cualquier parte.
 */
abstract class CrudController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function rules(Request $request, ?Model $record): array;

    /** @var list<string> */
    protected array $searchable = ['code', 'name'];

    /** @var list<string> filtros exactos permitidos por query string */
    protected array $filters = [];

    /** @var list<string> */
    protected array $sortable = ['code', 'name', 'created_at'];

    protected string $defaultSort = 'code';

    protected function query(Request $request): Builder
    {
        return ($this->model())::query();
    }

    protected function transform(Model $m): array
    {
        return $m->toArray();
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        return $data;
    }

    protected function afterSave(Model $record, Request $request): void {}

    protected function beforeDelete(Model $record): void {}

    public function index(Request $request): JsonResponse
    {
        $q = $this->query($request);
        foreach ($this->filters as $f) {
            if ($request->filled($f)) {
                $val = $request->input($f);
                $q->where($f, in_array($val, ['true', 'false'], true) ? $val === 'true' : $val);
            }
        }
        self::applySearch($q, (string) $request->input('q', ''), $this->searchable);

        $sort = in_array($request->input('sort'), $this->sortable, true) ? $request->input('sort') : $this->defaultSort;
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $q->orderBy($sort, $dir);

        if ($request->boolean('all')) {
            $rows = $q->limit(5000)->get();

            return response()->json(['data' => $rows->map(fn ($m) => $this->transform($m))->values()]);
        }
        $per = min(max((int) $request->input('perPage', 25), 1), 200);
        $page = $q->paginate($per);

        return response()->json([
            'data' => collect($page->items())->map(fn ($m) => $this->transform($m))->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->transform($this->find($request, $id))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request, null));
        $class = $this->model();
        $record = new $class;
        $record = $this->persist($record, $data, $request);

        return response()->json(['data' => $this->transform($record->refresh())], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $record = $this->find($request, $id);
        $data = $request->validate($this->rules($request, $record));
        $record = $this->persist($record, $data, $request);

        return response()->json(['data' => $this->transform($record->refresh())]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $record = $this->find($request, $id);
        $this->beforeDelete($record);
        try {
            $record->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23503') {
                throw ApiException::conflict('IN_USE', 'No se puede eliminar: el registro está en uso. Puede desactivarlo.');
            }
            throw $e;
        }

        return response()->json(['ok' => true]);
    }

    protected function find(Request $request, string $id): Model
    {
        return $this->query($request)->findOrFail($id);
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        try {
            return DB::transaction(function () use ($record, $data, $request) {
                $data = $this->beforeSave($record, $data, $request);
                $record->fill($data)->save();
                $this->afterSave($record, $request);

                return $record;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ApiException::conflict('DUPLICATE', 'Ya existe un registro con ese código.');
            }
            throw $e;
        }
    }

    public static function applySearch(Builder $q, string $term, array $columns): void
    {
        $term = trim($term);
        if ($term === '' || ! $columns) {
            return;
        }
        $anywhere = str_starts_with($term, '*');
        $term = ltrim($term, '*');
        if ($term === '') {
            return;
        }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term);
        $pattern = $anywhere ? "%{$like}%" : "{$like}%";
        $q->where(function (Builder $w) use ($columns, $pattern, $like, $anywhere) {
            foreach ($columns as $c) {
                $w->orWhere($c, 'ILIKE', $pattern);
            }
            // Las descripciones también se buscan por palabra para no obligar a escribir desde el inicio.
            if (! $anywhere && in_array('description', $columns, true)) {
                $w->orWhere('description', 'ILIKE', "% {$like}%");
            }
        });
    }
}
