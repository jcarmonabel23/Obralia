<?php

namespace Tests\Feature;

use App\Models\Input;
use App\Models\PriceBook;
use App\Support\Context\DbContext;

class CompanyIsolationTest extends ObraliaTestCase
{
    public function test_rls_hides_other_company_rows_even_without_where(): void
    {
        $a = $this->company('A');
        $b = $this->company('B');
        DbContext::forCompany($a->id, function () {
            $book = PriceBook::where('is_default', true)->firstOrFail();
            Input::create(['price_book_id' => $book->id, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'SACO', 'price' => 10, 'currency_code' => 'USD']);
        });

        $this->assertSame(1, DbContext::forCompany($a->id, fn () => Input::count()));
        $this->assertSame(0, DbContext::forCompany($b->id, fn () => Input::count()));
        $this->assertSame(0, Input::count(), 'sin empresa en contexto no se ve nada');
    }

    public function test_permissions_depend_on_company(): void
    {
        $a = $this->company('A');
        $b = $this->company('B');
        $s = $this->login($this->user('pedro@test.local', [
            $a->id => [false, ['PRC_INPUTS' => 'ESTIMATOR']],
            $b->id => [false, ['PRC_INPUTS' => 'VIEWER']],
        ])->email);

        $this->assertContains('add_new', $s['permissions']['PRC_INPUTS']);
        $bookA = DbContext::forCompany($a->id, fn () => PriceBook::where('is_default', true)->value('id'));
        $payload = ['price_book_id' => $bookA, 'input_type' => 'MATERIAL', 'code' => 'ARENA', 'description' => 'ARENA LAVADA', 'unit_code' => 'M3', 'price' => 28, 'currency_code' => 'USD'];
        $this->as($s, $a->id)->postJson('/api/v1/prices/inputs', $payload)->assertCreated();

        // En B solo consulta
        $s = $this->as($s, $a->id)->postJson('/api/v1/auth/switch-company', ['companyId' => $b->id])->assertOk()->json() + $s;
        $this->assertNotContains('add_new', $s['permissions']['PRC_INPUTS']);
        $this->as($s, $b->id)->postJson('/api/v1/prices/inputs', $payload)->assertForbidden();
        $this->as($s, $b->id)->getJson('/api/v1/prices/inputs')->assertOk()->assertJsonPath('meta.total', 0);
        // Cabecera de la empresa anterior → 409
        $this->as($s, $a->id)->getJson('/api/v1/prices/inputs')->assertStatus(409)->assertJsonPath('error.code', 'COMPANY_CHANGED');
    }

    public function test_platform_admin_creates_company_while_working_in_another(): void
    {
        $a = $this->company('A');
        $s = $this->login($this->user('root@test.local', [$a->id => [true, []]], true)->email);
        $id = $this->as($s, $a->id)->postJson('/api/v1/admin/companies', ['code' => 'NUEVA', 'name' => 'Nueva', 'legal_name' => 'Nueva, C.A.', 'rif' => 'J-12345678-9'])
            ->assertCreated()->json('data.id');
        $this->assertSame(1, DbContext::forCompany($id, fn () => PriceBook::count()));
        $this->assertSame(1, DbContext::forCompany($a->id, fn () => PriceBook::count()));
    }

    public function test_cannot_switch_to_company_without_membership(): void
    {
        $a = $this->company('A');
        $b = $this->company('B');
        $s = $this->login($this->user('rosa@test.local', [$a->id => [false, ['DASHBOARD' => 'VIEWER']]])->email);
        $this->assertCount(1, $s['companies']);
        $this->as($s)->postJson('/api/v1/auth/switch-company', ['companyId' => $b->id])->assertForbidden();
    }

    public function test_company_admin_cannot_approve_global_rates(): void
    {
        $a = $this->company('A');
        $s = $this->login($this->user('gerente@test.local', [$a->id => [true, []]])->email);
        $this->assertNotContains('approve', $s['permissions']['SET_CURRENCIES'] ?? []);
        $this->assertContains('edit', $s['permissions']['PRC_INPUTS']);
        $this->as($s)->getJson('/api/v1/admin/companies')->assertForbidden();
    }
}
