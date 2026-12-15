<?php

namespace Tests\Feature;

use App\Livewire\Admin;
use App\Livewire\Settings\CompanyProfile;
use App\Mail\OtpMail;
use App\Models\User;
use App\Support\Context\DbContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/** Antes de producción: código de verificación opcional por usuario, logo y firmas de los reportes, solo tasa BCV. */
class WebCompanyOptionsTest extends ObraliaTestCase
{
    public function test_verification_code_can_be_turned_off_per_user(): void
    {
        $a = $this->company('A');
        $b = $this->company('B');
        $this->user('jefe@test.local', [$a->id => [true, []]]);
        $solo = $this->user('solo@test.local', [$a->id => [false, []]]);
        $doble = $this->user('doble@test.local', [$a->id => [false, []], $b->id => [false, []]]);

        // El administrador de la empresa lo desactiva a quien solo trabaja en ella.
        $this->webAs('jefe@test.local', '/seguridad/usuarios');
        Livewire::test(Admin\Users::class)->call('open', $solo->id)->assertSet('form.otpEnabled', true)
            ->set('form.otpEnabled', false)->call('saveProfile')->assertHasNoErrors();
        $this->assertFalse($solo->refresh()->otp_enabled);
        $this->assertDatabaseHas('auth_histories', ['user_id' => $solo->id, 'event' => 'OTP_DISABLED']);
        // A quien también trabaja en otra empresa, solo lo cambia el administrador de la plataforma.
        Livewire::test(Admin\Users::class)->call('open', $doble->id)->set('form.otpEnabled', false)->call('saveProfile');
        $this->assertTrue($doble->refresh()->otp_enabled);
        $this->post('/salir');

        // API: sin código, la respuesta ya trae la sesión.
        Mail::fake();
        $r = $this->postJson('/api/v1/auth/login', ['email' => 'solo@test.local', 'password' => self::PASS])->assertOk()
            ->assertJsonPath('otp', false)->assertJsonMissingPath('challenge');
        $this->assertNotEmpty($r->json('accessToken'));
        $this->postJson('/api/v1/auth/login', ['email' => 'jefe@test.local', 'password' => self::PASS])->assertOk()->assertJsonPath('otp', true);
        // Web: entra directo.
        $this->post('/ingresar', ['email' => 'solo@test.local', 'password' => self::PASS])->assertRedirect('/');
        Mail::assertNotSent(OtpMail::class, fn (OtpMail $m) => $m->hasTo('solo@test.local'));
        $this->get('/mi-cuenta')->assertOk();
        // La contraseña sigue siendo obligatoria.
        $this->post('/salir');
        $this->post('/ingresar', ['email' => 'solo@test.local', 'password' => 'mala'])->assertSessionHasErrors('email');
    }

    public function test_logo_and_signatures_in_reports(): void
    {
        $a = $this->company('A');
        $this->user('jefe@test.local', [$a->id => [true, []]]);
        $this->webAs('jefe@test.local', '/parametros/empresa');

        $c = Livewire::test(CompanyProfile::class)->assertSet('showLogo', false)->assertSet('signatures.0.title', 'Elaborado por')
            ->assertSet('signatures.2.title', 'Aprobado por');
        // Un archivo que no es imagen se rechaza.
        $c->set('logo', UploadedFile::fake()->create('logo.png', 10, 'image/png'))->assertHasErrors('logo');
        $c->set('logo', UploadedFile::fake()->image('logo.png', 1200, 400))->assertHasNoErrors()->assertSet('showLogo', true);
        $png = base64_decode(DbContext::forCompany($a->id, fn () => DB::table('company_logos')->value('data')));
        $this->assertSame([600, 200], array_slice(getimagesizefromstring($png), 0, 2), 'se reduce a 600 × 240 como máximo');

        $c->set('signatures.0.name', 'Ing. Ana Pérez')->set('signatures.0.civ_number', '123.456')
            ->set('signatures.1.name', 'Ing. Luis Gómez')->set('signatures.1.civ_number', '<b>')
            ->call('saveReports')->assertHasErrors('signatures.1.civ_number')
            ->set('signatures.1.civ_number', '98.765')->set('signatures.2.is_active', false)->call('saveReports')->assertHasNoErrors();

        // El encabezado y las firmas de los PDF.
        $html = DbContext::forCompany($a->id, fn () => view('exports.company-header', ['company' => $a->refresh(), 'docDate' => now(), 'title' => 'X'])->render()
            .view('exports.signatures')->render());
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertStringContainsString('Ing. Ana Pérez', $html);
        $this->assertStringContainsString('CIV 123.456', $html);
        $this->assertStringContainsString('Revisado por', $html);
        $this->assertStringNotContainsString('Aprobado por', $html);

        // Sin "mostrar logo", el reporte no lo lleva; al quitarlo se borra.
        $c->set('showLogo', false)->call('saveReports');
        $this->assertStringNotContainsString('data:image', view('exports.company-header', ['company' => $a->refresh(), 'docDate' => now(), 'title' => 'X'])->render());
        $c->call('removeLogo')->assertSet('logoPreview', null);
        $this->assertSame(0, DbContext::forCompany($a->id, fn () => DB::table('company_logos')->count()));
    }

    public function test_only_bcv_rate(): void
    {
        $a = $this->company('A');
        $this->user('jefe@test.local', [$a->id => [true, []]], true);
        $s = $this->login('jefe@test.local');
        $this->as($s)->postJson('/api/v1/settings/rates', ['date' => '2026-12-01', 'type' => 'PARALLEL', 'rate' => 1000])->assertUnprocessable();
        $this->as($s)->postJson('/api/v1/settings/rates', ['date' => '2026-12-01', 'type' => 'BCV', 'rate' => 900])->assertCreated();
        $this->as($s)->getJson('/api/v1/rates/latest')->assertOk()->assertJsonMissingPath('PARALLEL');
        $this->as($s)->getJson('/api/v1/settings/parameters')->assertOk()->assertDontSee('rate_type_default');
        $this->webAs('jefe@test.local', '/')->get('/')->assertSee('Tasa oficial BCV')->assertDontSee('Paralela');
    }
}
