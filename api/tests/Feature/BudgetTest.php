<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;

class BudgetTest extends ObraliaTestCase
{
    private string $cid;

    private array $s;

    private string $tpl;

    private string $cement;

    protected function setUp(): void
    {
        parent::setUp();
        $c = $this->company('A');
        $this->cid = $c->id;
        ExchangeRate::create(['rate_date' => '2026-01-10', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        ExchangeRate::create(['rate_date' => '2026-02-10', 'rate_type' => 'BCV', 'rate' => '200', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        DbContext::forCompany($c->id, function () {
            \App\Models\Bonus::query()->delete();
            $book = PriceBook::where('is_default', true)->value('id');
            $mk = fn ($t, $code, $price, $x = []) => Input::create($x + ['price_book_id' => $book, 'input_type' => $t, 'code' => $code, 'description' => $code, 'unit_code' => 'UND', 'price' => $price, 'currency_code' => 'USD']);
            $cem = $mk('MATERIAL', 'CEM', 10, ['waste_pct' => 5]);
            $tool = $mk('EQUIPMENT', 'TROMPO', 1000, ['depreciation' => '0.01']);
            $man = $mk('LABOR', 'OBRERO', 2000, ['currency_code' => 'VES']); // 20 USD a tasa 100
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'covenin_code' => 'E.2', 'description' => 'PARTIDA UNO', 'unit_code' => 'M3', 'yield' => 10]);
            foreach ([[$cem, 2], [$tool, 1], [$man, 3]] as $i => [$in, $q]) {
                ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $in->id, 'quantity' => $q, 'order_list' => $i]);
            }
            $this->tpl = $t->id;
            $this->cement = $cem->id;
        });
        $this->s = $this->login($this->user('gerente@test.local', [$c->id => [true, []]])->email);
    }

    private function project(array $extra = []): string
    {
        return $this->as($this->s)->postJson('/api/v1/projects', $extra + ['name' => 'Obra', 'budget_date' => '2026-01-15', 'social_benefits_pct' => 100, 'admin_pct' => 10, 'utility_pct' => 10, 'vat_pct' => 16])
            ->assertCreated()->json('data.id');
    }

    private function addTemplate(string $pid, float $qty = 5): string
    {
        return $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [['template_id' => $this->tpl, 'quantity' => $qty]]])->assertCreated()->json('data.ids.0');
    }

    private function budget(string $pid): array
    {
        return $this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget")->assertOk()->json('data');
    }

    /** MAT 2×10×1,05=21; EQU 1000×0,01÷10=1; MO 3×20×2÷10=12; CD 34; +10 % = 37,40; +10 % = 41,14. */
    public function test_budget_from_template_uses_frozen_rate_and_totals(): void
    {
        $pid = $this->project();
        $this->addTemplate($pid);
        $b = $this->budget($pid);
        $this->assertSame('41.1400', $b['items'][0]['unit_price']);
        $this->assertSame('205.7000', $b['totals']['subtotal']);
        $this->assertSame('32.9100', $b['totals']['vat']);
        $this->assertSame('238.6100', $b['totals']['total']);
        $this->assertSame('23861.00', $b['totals']['equivalent']['total']);

        // Una tasa nueva no altera la obra; cambiar la fecha del presupuesto sí toma otra tasa (MO: 6/ud).
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/recalculate")->assertOk()->assertJson(['changed' => 0]);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}", ['budget_date' => '2026-02-15'])->assertOk()->assertJsonPath('data.budget_rate', '200.00000000');
        $this->assertSame('33.8800', $this->budget($pid)['items'][0]['unit_price']);
    }

    public function test_vat_only_on_utility(): void
    {
        $pid = $this->project(['vat_application' => 'UTILITY']);
        $this->addTemplate($pid, 100);
        $this->assertSame('59.8400', $this->budget($pid)['totals']['vat']); // 3,74 × 100 × 16 %
    }

    public function test_project_prices_are_independent_and_propagate(): void
    {
        $pid = $this->project();
        $a = $this->addTemplate($pid);
        $this->addTemplate($pid, 1);
        $inputs = collect($this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget/inputs")->assertOk()->json('data'))->keyBy('code');
        $this->assertCount(3, $inputs, 'dos partidas iguales comparten insumos');
        $this->assertSame('12.6000', $inputs['CEM']['quantity']); // 2 × 1,05 × 6
        $this->assertSame('1.8000', $inputs['OBRERO']['quantity']); // 3 ÷ 10 × 6 días

        // Cambiar la base de precios no toca la obra hasta pedirlo.
        DbContext::forCompany($this->cid, fn () => Input::whereKey($this->cement)->update(['price' => 20]));
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/recalculate")->assertJson(['changed' => 0]);
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/refresh-prices")->assertOk()->assertJson(['inputs' => 1, 'changed' => 2]);
        // Y cambiarlo en la obra recalcula todas sus partidas.
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/inputs/{$inputs['CEM']['id']}", ['price' => 10])->assertOk()->assertJson(['changed' => 2]);
        $this->assertSame('41.1400', $this->budget($pid)['items'][0]['unit_price']);
        $this->as($this->s)->deleteJson("/api/v1/projects/{$pid}/budget/inputs/{$inputs['CEM']['id']}")->assertStatus(409);
        $this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget/items/{$a}")->assertOk()->assertJsonPath('apu.unitPrice', '41.14')->assertJsonPath('data.number', '1');
    }

    public function test_solve_for_price(): void
    {
        $pid = $this->project();
        $id = $this->addTemplate($pid);
        $url = "/api/v1/projects/{$pid}/budget/items/{$id}/solve";
        $this->as($this->s)->postJson($url, ['target_price' => 45, 'method' => 'UTILITY'])->assertOk()->assertJsonPath('data.achieved', '45.00');
        foreach (['44.37', '51.01', '99.99'] as $goal) {
            $this->as($this->s)->postJson($url, ['target_price' => $goal, 'method' => 'UTILITY'])->assertOk()->assertJsonPath('data.achieved', $goal);
        }
        $this->assertSame('41.1400', $this->budget($pid)['items'][0]['unit_price'], 'simular no guarda');
        $this->as($this->s)->postJson($url, ['target_price' => 30, 'method' => 'UTILITY'])->assertStatus(422)->assertJsonPath('error.code', 'TARGET_TOO_LOW');
        $this->as($this->s)->postJson($url, ['target_price' => 20, 'method' => 'YIELD'])->assertStatus(422)->assertJsonPath('error.code', 'TARGET_TOO_LOW');
        $r = $this->as($this->s)->postJson($url, ['target_price' => 38, 'method' => 'YIELD', 'apply' => true])->assertOk()->json('data');
        $this->assertEqualsWithDelta(38, (float) $r['achieved'], 0.02);
        $this->assertSame((float) $r['achieved'], (float) $this->budget($pid)['items'][0]['unit_price']);
    }

    public function test_assumed_price_and_currency_change(): void
    {
        $pid = $this->project();
        $id = $this->addTemplate($pid);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$id}", ['assumed_price' => 50])->assertOk();
        $it = $this->budget($pid)['items'][0];
        $this->assertSame(['50.0000', '41.1400', '250.0000'], [$it['unit_price'], $it['calculated_price'], $it['total']]);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}", ['currency_code' => 'VES'])->assertOk();
        $it = $this->budget($pid)['items'][0];
        $this->assertSame(['5000.0000', '4114.0000'], [$it['unit_price'], $it['calculated_price']]);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$id}", ['assumed_price' => null])->assertOk();
        $this->assertSame('4114.0000', $this->budget($pid)['items'][0]['unit_price']);
    }

    public function test_chapters_move_sort_and_delete(): void
    {
        $pid = $this->project();
        $base = "/api/v1/projects/{$pid}/budget/items";
        $add = fn (string $type, string $d, ?string $cov = null, ?string $before = null) => $this->as($this->s)
            ->postJson($base, ['row_type' => $type, 'description' => $d, 'covenin_code' => $cov, 'before_id' => $before])->assertCreated()->json('data.id');
        $c1 = $add('CHAPTER', 'C1');
        $x = $add('ITEM', 'x', 'E.9');
        $add('ITEM', 'y', 'E.1');
        $c2 = $add('CHAPTER', 'C2');
        $add('ITEM', 'z');
        $add('ITEM', 'w', 'E.5', $x);
        $order = fn () => implode(' ', array_column($this->budget($pid)['items'], 'description'));
        $this->assertSame('C1 w x y C2 z', $order());
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/sort")->assertOk();
        $this->assertSame('C1 y w x C2 z', $order());
        $this->as($this->s)->postJson("{$base}/{$c2}/move", ['before_id' => $c1])->assertOk();
        $this->assertSame('C2 z C1 y w x', $order());
        $this->as($this->s)->postJson("{$base}/{$x}/move", ['before_id' => null])->assertOk();
        $this->as($this->s)->postJson("{$base}/{$c1}/move", ['before_id' => $x])->assertOk();
        $this->assertSame('C2 z C1 y w x', $order());
        $this->as($this->s)->deleteJson("{$base}/{$c2}?withItems=1")->assertOk();
        $this->assertSame('C1 y w x', $order());
        $this->as($this->s)->deleteJson("{$base}/{$c1}")->assertOk();
        $b = $this->budget($pid);
        $this->assertSame([1, 2, 3], array_column($b['items'], 'position'));
        $this->assertSame('Sin capítulo', $b['chapters'][0]['name']);
    }

    public function test_protected_budget_rejects_changes(): void
    {
        $pid = $this->project();
        $id = $this->addTemplate($pid);
        $base = "/api/v1/projects/{$pid}/budget";
        $this->as($this->s)->postJson("{$base}/protect")->assertOk();
        $this->as($this->s)->putJson("{$base}/items/{$id}", ['quantity' => 9])->assertStatus(409)->assertJsonPath('error.code', 'BUDGET_PROTECTED');
        $this->as($this->s)->deleteJson("{$base}/items/{$id}")->assertStatus(409);
        $this->as($this->s)->postJson("{$base}/refresh-prices")->assertStatus(409);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}", ['utility_pct' => 30])->assertStatus(409);
        $this->as($this->s)->deleteJson("/api/v1/projects/{$pid}")->assertStatus(409);
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}", ['status' => 'IN_PROGRESS'])->assertOk();

        // El presupuestista edita, pero no puede desproteger.
        $est = $this->login($this->user('pedro@test.local', [$this->cid => [false, ['PRJ_PROJECTS' => 'ESTIMATOR', 'PRJ_BUDGETS' => 'ESTIMATOR']]])->email);
        $this->as($est)->postJson("{$base}/unprotect")->assertForbidden();
        $this->as($this->s)->postJson("{$base}/unprotect")->assertOk();
        $this->as($est)->putJson("{$base}/items/{$id}", ['quantity' => 9])->assertOk();
        $this->assertSame('9.0000', $this->budget($pid)['items'][0]['quantity']);
    }

    public function test_scope_by_assigned_project(): void
    {
        $mine = $this->project(['name' => 'Mía']);
        $other = $this->project(['name' => 'Ajena']);
        $u = $this->user('rosa@test.local', [$this->cid => [false, ['PRJ_PROJECTS' => 'RESIDENT', 'PRJ_BUDGETS' => 'RESIDENT']]]);
        $this->as($this->s)->putJson("/api/v1/projects/{$mine}/members", ['userIds' => [$u->id]])->assertOk();
        $r = $this->login($u->email);
        $this->as($r)->getJson('/api/v1/projects')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine);
        $this->as($r)->getJson("/api/v1/projects/{$mine}/budget")->assertOk();
        foreach (["/api/v1/projects/{$other}", "/api/v1/projects/{$other}/budget", "/api/v1/projects/{$other}/budget/inputs"] as $url) {
            $this->as($r)->getJson($url)->assertNotFound();
        }
        $this->as($r)->putJson("/api/v1/projects/{$other}", ['name' => 'X'])->assertNotFound();
        $this->as($r)->postJson("/api/v1/projects/{$other}/budget/recalculate")->assertNotFound();
        $this->as($r)->putJson("/api/v1/projects/{$mine}/members", ['userIds' => []])->assertForbidden();
    }

    public function test_other_company_cannot_reach_project(): void
    {
        $pid = $this->project();
        $b = $this->company('B');
        $s = $this->login($this->user('otra@test.local', [$b->id => [true, []]])->email);
        $this->as($s)->getJson("/api/v1/projects/{$pid}")->assertNotFound();
        $this->as($s)->getJson("/api/v1/projects/{$pid}/budget")->assertNotFound();
        $this->as($s)->postJson('/api/v1/projects', ['name' => 'X', 'price_book_id' => DbContext::forCompany($this->cid, fn () => PriceBook::value('id'))])->assertStatus(422);
    }

    public function test_duplicate_copies_budget(): void
    {
        $pid = $this->project();
        $this->addTemplate($pid);
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $copy = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/duplicate", ['code' => 'copia', 'name' => 'Copia'])->assertCreated()->json('data.id');
        $this->assertSame('238.6100', $this->budget($copy)['totals']['total']);
        $cem = collect($this->as($this->s)->getJson("/api/v1/projects/{$copy}/budget/inputs")->json('data'))->firstWhere('code', 'CEM');
        $this->as($this->s)->putJson("/api/v1/projects/{$copy}/budget/inputs/{$cem['id']}", ['price' => 99])->assertOk()->assertJson(['changed' => 1]);
        $this->assertSame('238.6100', $this->budget($pid)['totals']['total'], 'la original no cambia');
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/duplicate", ['code' => 'COPIA', 'name' => 'X'])->assertStatus(409);
        $this->as($this->s)->deleteJson("/api/v1/projects/{$copy}")->assertOk();
        $this->as($this->s)->getJson("/api/v1/projects/{$copy}")->assertNotFound();
        $this->assertCount(1, $this->budget($pid)['items']);
    }

    public function test_same_code_from_another_book_does_not_take_wrong_price(): void
    {
        $pid = $this->project();
        $id = $this->addTemplate($pid);
        $other = DbContext::forCompany($this->cid, function () {
            $b = PriceBook::create(['code' => 'OTRA', 'name' => 'Otra', 'currency_code' => 'USD']);

            return Input::create(['price_book_id' => $b->id, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO BLANCO', 'unit_code' => 'UND', 'price' => 30, 'currency_code' => 'USD'])->id;
        });
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$id}/lines", ['lines' => [['input_id' => $this->cement, 'quantity' => 1], ['input_id' => $other, 'quantity' => 1]]])->assertOk();
        $m = $this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget/items/{$id}")->json('apu.materials');
        $this->assertSame(['CEM', 'CEM-2'], array_column($m, 'code'));
        $this->assertSame(['10.5000', '30.0000'], array_column($m, 'total'));
    }

    public function test_exports(): void
    {
        $pid = $this->project();
        $id = $this->addTemplate($pid);
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items", ['row_type' => 'ITEM', 'description' => '=1+1 <script>', 'assumed_price' => 3, 'quantity' => 1])->assertCreated();
        foreach (['budget', 'apu', 'inputs'] as $doc) {
            $r = $this->as($this->s)->get("/api/v1/projects/{$pid}/budget/export?doc={$doc}&format=pdf")->assertOk();
            $this->assertStringStartsWith('%PDF-', $r->getContent());
            $r = $this->as($this->s)->get("/api/v1/projects/{$pid}/budget/export?doc={$doc}&format=xlsx")->assertOk();
            $this->assertStringStartsWith('PK', file_get_contents($r->baseResponse->getFile()->getPathname()));
        }
        $this->as($this->s)->get("/api/v1/projects/{$pid}/budget/export?doc=apu&format=pdf&itemId={$id}")->assertOk();
        $r = $this->login($this->user('r@test.local', [$this->cid => [false, ['PRJ_BUDGETS' => 'RESIDENT']]])->email);
        $this->as($r)->getJson("/api/v1/projects/{$pid}/budget/export?doc=budget&format=pdf")->assertForbidden();
    }
}
