<?php

namespace App\Support\Context;

use App\Models\Company;
use App\Models\User;
use App\Models\UserSession;

/**
 * Contexto de la petición actual: quién, en qué empresa y con qué permisos.
 * Se registra como singleton (scoped) y lo llenan los middleware TraceRequest y AuthenticateToken.
 */
class RequestContext
{
    public string $traceId;

    public ?User $user = null;

    public ?UserSession $session = null;

    public ?Company $company = null;

    /** @var array<string, list<string>> módulo => permisos efectivos */
    public array $permissions = [];

    public bool $isCompanyAdmin = false;

    public function __construct()
    {
        $this->traceId = (string) \Illuminate\Support\Str::uuid();
    }

    public function userId(): ?string
    {
        return $this->user?->id;
    }

    public function companyId(): ?string
    {
        return $this->company?->id;
    }

    public function isPlatformAdmin(): bool
    {
        return (bool) $this->user?->is_platform_admin;
    }

    public function can(string $module, string $permission): bool
    {
        return in_array($permission, $this->permissions[$module] ?? [], true);
    }
}
