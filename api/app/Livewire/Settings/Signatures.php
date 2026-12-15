<?php

namespace App\Livewire\Settings;

use App\Livewire\CrudPage;

class Signatures extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Firmas de documentos', 'entity' => 'Firma', 'module' => 'SET_PARAMETERS', 'path' => 'settings/signatures', 'noSearch' => true, 'addPerm' => 'edit', 'deletePerm' => 'edit'];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'position', 'label' => 'Posición'],
            ['key' => 'title', 'label' => 'Título'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'civ_number', 'label' => 'CIV'],
        ];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'position', 'label' => 'Posición (1-6)', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 6, 'step' => 1],
            ['name' => 'title', 'label' => 'Título', 'required' => true, 'placeholder' => 'Elaborado por'],
            ['name' => 'name', 'label' => 'Nombre'],
            ['name' => 'id_number', 'label' => 'Cédula'],
            ['name' => 'civ_number', 'label' => 'Nº CIV'],
            ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['is_active' => true];
    }

    protected function canDelete(array $row): bool
    {
        return true;
    }
}
