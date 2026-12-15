<?php

namespace App\Livewire\Admin;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Usuarios de la empresa activa y sus permisos por módulo. */
class Users extends Component
{
    #[Url(except: '')]
    public string $q = '';

    /** Usuario abierto en el panel lateral. */
    public ?string $sel = null;

    public string $tab = 'perms';

    public array $form = [];

    /** módulo => ['roleIds' => [], 'permissions' => []] */
    public array $assign = [];

    public bool $creating = false;

    public array $new = [];

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nombre completo', 'required' => true],
            ['name' => 'email', 'label' => 'Correo', 'type' => 'email', 'required' => true, 'disabledOnEdit' => true],
            ['name' => 'position', 'label' => 'Cargo'],
            ['name' => 'phone', 'label' => 'Teléfono'],
            ['name' => 'idNumber', 'label' => 'Cédula'],
            ['name' => 'isCompanyAdmin', 'label' => 'Administrador de esta empresa', 'type' => 'switch', 'hint' => 'Todos los permisos de la empresa (las tasas globales solo en consulta).'],
        ];
    }

    public function open(string $id): void
    {
        $this->resetErrorBag();
        $this->sel = $id;
        $this->tab = 'perms';
        $this->loadUser();
    }

    public function close(): void
    {
        $this->sel = null;
    }

    private function loadUser(): void
    {
        $d = $this->api('GET', 'admin/users/'.$this->sel)['data'];
        $this->form = array_intersect_key($d, array_flip(['name', 'email', 'position', 'phone', 'idNumber', 'isCompanyAdmin', 'isActive', 'otpEnabled']));
        $this->assign = [];
        foreach ($d['modules'] as $m) {
            $this->assign[$m['moduleCode']] = ['roleIds' => $m['roleIds'], 'permissions' => $m['permissions']];
        }
    }

    public function startCreate(): void
    {
        $this->authorizeModule('ADM_USERS', 'add_new');
        $this->resetErrorBag();
        $this->new = ['isCompanyAdmin' => false];
        $this->creating = true;
    }

    public function create(): void
    {
        $r = $this->api('POST', 'admin/users', $this->new, 'new')['data'];
        $this->toast($r['addedExisting'] ? 'El usuario ya existía en Obralia: se agregó a esta empresa.' : 'Usuario creado. Recibirá una contraseña temporal por correo.');
        $this->creating = false;
        $this->open($r['id']);
    }

    public function saveProfile(): void
    {
        $body = array_intersect_key($this->form, array_flip(['name', 'position', 'phone', 'idNumber', 'isCompanyAdmin', 'isActive', 'otpEnabled']));
        $this->api('PUT', 'admin/users/'.$this->sel, $body, 'form');
        $this->toast('Usuario actualizado.');
    }

    public function applyRoleToGroup(string $parent, string $roleId): void
    {
        if ($roleId === '') {
            return;
        }
        $mods = collect($this->catalog()['modules'])->where('scope', '!=', 'platform');
        $kids = $mods->where('parent_code', $parent);
        foreach ($kids->isEmpty() ? $mods->where('code', $parent) : $kids as $m) {
            $this->assign[$m['code']] = ['roleIds' => [$roleId], 'permissions' => $this->assign[$m['code']]['permissions'] ?? []];
        }
    }

    public function savePermissions(): void
    {
        $modules = [];
        foreach ($this->assign as $code => $x) {
            $roles = array_values(array_filter($x['roleIds'] ?? []));
            $perms = array_values(array_diff(array_filter($x['permissions'] ?? []), $this->fromRoles($code)));
            if ($roles || $perms) {
                $modules[] = ['moduleCode' => $code, 'roleIds' => $roles, 'permissions' => $perms];
            }
        }
        $this->api('PUT', 'admin/users/'.$this->sel.'/modules', ['modules' => $modules]);
        $this->toast('Permisos guardados. Se aplican en la próxima acción del usuario.');
        $this->loadUser();
    }

    public function action(string $what): void
    {
        $msg = ['reset-password' => 'Contraseña temporal enviada por correo.', 'unlock' => 'Usuario desbloqueado.', 'revoke-sessions' => 'Sesiones cerradas.'];
        abort_unless(isset($msg[$what]), 404);
        $this->api('POST', 'admin/users/'.$this->sel.'/'.$what);
        $this->toast($msg[$what]);
    }

    public function removeFromCompany(): void
    {
        $this->api('DELETE', 'admin/users/'.$this->sel);
        $this->toast('Usuario retirado de la empresa.');
        $this->sel = null;
    }

    private function catalog(): array
    {
        return once(fn () => $this->api('GET', 'admin/catalog'));
    }

    /** Permisos que el módulo recibe de los roles asignados. */
    protected function fromRoles(string $code): array
    {
        $cat = $this->catalog();
        $allowed = collect($cat['modules'])->firstWhere('code', $code)['permissions'] ?? [];
        $ids = $this->assign[$code]['roleIds'] ?? [];
        $perms = collect($cat['roles'])->whereIn('id', $ids)->pluck('permissions')->flatten()->unique()->all();

        return array_values(array_intersect($allowed, $perms));
    }

    public function render()
    {
        $detail = null;
        $catalog = null;
        if ($this->sel) {
            $detail = $this->api('GET', 'admin/users/'.$this->sel)['data'];
            $catalog = $this->catalog();
        }

        return view('livewire.admin.users', [
            'rows' => $this->api('GET', 'admin/users', ['q' => $this->q])['data'] ?? [],
            'company' => $this->ctx()->company,
            'detail' => $detail,
            'catalog' => $catalog,
            'me' => $this->ctx()->userId(),
            'platform' => $this->ctx()->isPlatformAdmin(),
            'edit' => $this->can('ADM_USERS', 'edit'),
            'fields' => $this->fields(),
            'byRole' => fn (string $code) => $this->fromRoles($code),
        ])->title('Usuarios y permisos');
    }
}
