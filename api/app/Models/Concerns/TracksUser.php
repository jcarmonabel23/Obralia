<?php

namespace App\Models\Concerns;

use App\Support\Context\RequestContext;

/** Completa created_by / updated_by con el usuario autenticado (solo en tablas que tienen ambas columnas). */
trait TracksUser
{
    public static function bootTracksUser(): void
    {
        static::creating(function ($model) {
            if ($uid = app(RequestContext::class)->userId()) {
                $model->created_by ??= $uid;
                $model->updated_by = $uid;
            }
        });
        static::updating(function ($model) {
            if ($uid = app(RequestContext::class)->userId()) {
                $model->updated_by = $uid;
            }
        });
    }
}
