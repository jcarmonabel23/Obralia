<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Support\Context\RequestContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Alcance de datos por obra: con "view_all" se ven todas las obras de la empresa; con "view",
 * solo las asignadas en project_users. Una obra fuera de alcance responde 404, como si no existiera.
 */
final class ProjectAccess
{
    private const PROJECTS = ['PRJ_PROJECTS', 'PRJ_BUDGETS'];

    private function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    /** @param list<string> $modules módulos cuyo "view_all" da acceso a todas las obras */
    public function query(array $modules = self::PROJECTS): Builder
    {
        $q = Project::query();
        if (! $this->seesAll($modules)) {
            $q->whereIn('projects.id', fn ($s) => $s->select('project_id')->from('project_users')->where('user_id', $this->ctx()->userId()));
        }

        return $q;
    }

    public function find(string $id, array $modules = self::PROJECTS): Project
    {
        return $this->query($modules)->findOrFail($id);
    }

    public function seesAll(array $modules = self::PROJECTS): bool
    {
        return array_any($modules, fn (string $m) => $this->ctx()->can($m, 'view_all'));
    }
}
