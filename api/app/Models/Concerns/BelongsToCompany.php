<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\Context\DbContext;

/**
 * Modelos de negocio por empresa. El aislamiento real lo hace RLS en PostgreSQL;
 * esto solo completa company_id al crear para que Eloquent lo conozca.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::creating(function ($model) {
            if (empty($model->company_id)) {
                // La empresa de la conexión (la misma que usa RLS), no la de la sesión: dentro de
                // DbContext::forCompany() pueden ser distintas (p. ej. al inicializar una empresa nueva).
                $model->company_id = DbContext::companyId();
            }
        });
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
