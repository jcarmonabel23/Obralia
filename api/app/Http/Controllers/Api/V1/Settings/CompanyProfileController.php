<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Admin\CompaniesController;
use App\Http\Controllers\Controller;
use App\Models\Signature;
use App\Support\Context\RequestContext;
use App\Support\Export\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Datos fiscales y de contacto de la empresa activa, y lo que la identifica en los reportes (logo y firmas). */
class CompanyProfileController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => app(RequestContext::class)->company]);
    }

    public function update(Request $request): JsonResponse
    {
        $company = app(RequestContext::class)->company;
        $data = $request->validate(CompaniesController::rulesFor($company, true));
        $company->fill($data)->save();

        return response()->json(['data' => $company->refresh()]);
    }

    /** Logo (vista previa), si se imprime, y las firmas de elaborado, revisado y aprobado por. */
    public function reports(): JsonResponse
    {
        $company = app(RequestContext::class)->company;
        $logo = DB::table('company_logos')->where('company_id', $company->id)->value('data');
        $sig = Signature::orderBy('position')->get()->keyBy('position');

        return response()->json(['data' => [
            'showLogo' => (bool) $company->show_logo,
            'logo' => $logo ? 'data:image/png;base64,'.$logo : null,
            'signatures' => collect(Branding::ROLES)->map(fn ($title, $pos) => [
                'position' => $pos, 'title' => $title, 'name' => $sig[$pos]->name ?? null,
                'civ_number' => $sig[$pos]->civ_number ?? null, 'is_active' => (bool) ($sig[$pos]->is_active ?? true),
            ])->values(),
        ]]);
    }

    public function saveReports(Request $request): JsonResponse
    {
        $data = $request->validate([
            'showLogo' => ['required', 'boolean'],
            'signatures' => ['required', 'array', 'size:3'],
            'signatures.*.position' => ['required', 'integer', 'distinct', 'between:1,3'],
            'signatures.*.name' => ['nullable', 'string', 'max:150'],
            'signatures.*.civ_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9A-Za-z.\- ]*$/'],
            'signatures.*.is_active' => ['required', 'boolean'],
        ], ['signatures.*.civ_number.regex' => 'El CIV solo lleva números, letras, puntos y guiones.'], [
            'signatures.*.name' => 'nombre', 'signatures.*.civ_number' => 'CIV',
        ]);
        $company = app(RequestContext::class)->company;
        DB::transaction(function () use ($data, $company) {
            $company->forceFill(['show_logo' => $data['showLogo']])->save();
            foreach ($data['signatures'] as $s) {
                Signature::updateOrCreate(['position' => $s['position']], [
                    'title' => Branding::ROLES[$s['position']],
                    'name' => trim((string) ($s['name'] ?? '')) ?: null,
                    'civ_number' => trim((string) ($s['civ_number'] ?? '')) ?: null,
                    'is_active' => $s['is_active'],
                ]);
            }
        });

        return $this->reports();
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:'.(Branding::MAX_BYTES / 1024)]],
            ['logo.max' => 'El logo no puede pasar de 1 MB.', 'logo.mimes' => 'El logo debe ser PNG o JPG.'], ['logo' => 'logo']);
        $png = Branding::normalize((string) file_get_contents($request->file('logo')->getRealPath()));
        $company = app(RequestContext::class)->company;
        DB::table('company_logos')->updateOrInsert(['company_id' => $company->id], ['mime' => 'image/png', 'data' => $png, 'updated_at' => now(), 'created_at' => now()]);
        if (! $company->show_logo) {
            $company->forceFill(['show_logo' => true])->save();
        }

        return $this->reports();
    }

    public function deleteLogo(): JsonResponse
    {
        $company = app(RequestContext::class)->company;
        DB::table('company_logos')->where('company_id', $company->id)->delete();
        $company->forceFill(['show_logo' => false])->save();

        return $this->reports();
    }
}
