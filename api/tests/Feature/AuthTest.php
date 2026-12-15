<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use Illuminate\Support\Facades\Mail;

class AuthTest extends ObraliaTestCase
{
    public function test_login_requires_otp_and_returns_session(): void
    {
        $c = $this->company('A');
        $this->user('ana@test.local', [$c->id => [true, []]]);
        $s = $this->login('ana@test.local');

        $this->assertNotEmpty($s['accessToken']);
        $this->assertSame('A', $s['activeCompany']['code']);
        $this->assertTrue($s['isCompanyAdmin']);
        $this->as($s)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.email', 'ana@test.local');
    }

    public function test_wrong_password_is_generic_and_locks_after_five(): void
    {
        $this->user('ana@test.local');
        $this->postJson('/api/v1/auth/login', ['email' => 'nadie@test.local', 'password' => 'x'])
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'ana@test.local', 'password' => 'mala'])->assertStatus(401);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@test.local', 'password' => 'mala'])->assertStatus(423);
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@test.local', 'password' => self::PASS])->assertStatus(423);
    }

    public function test_forwarded_for_is_ignored_without_trusted_proxies(): void
    {
        $this->user('ana@test.local');
        $this->withHeader('X-Forwarded-For', '203.0.113.9')
            ->postJson('/api/v1/auth/login', ['email' => 'ana@test.local', 'password' => 'mala'])->assertStatus(401);
        $this->assertSame('127.0.0.1', \Illuminate\Support\Facades\DB::table('auth_histories')->latest('created_at')->value('ip'));
    }

    public function test_otp_wrong_code_and_single_use(): void
    {
        $this->user('ana@test.local');
        Mail::fake();
        $ch = $this->postJson('/api/v1/auth/login', ['email' => 'ana@test.local', 'password' => self::PASS])->json('challenge');
        $code = null;
        Mail::assertSent(OtpMail::class, function ($m) use (&$code) { $code = $m->code; return true; });

        $this->postJson('/api/v1/auth/otp/verify', ['challenge' => $ch, 'code' => $code === '000000' ? '111111' : '000000'])->assertStatus(401);
        $this->postJson('/api/v1/auth/otp/verify', ['challenge' => $ch, 'code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['challenge' => $ch, 'code' => $code])->assertStatus(401);
    }

    public function test_refresh_rotates_and_detects_reuse(): void
    {
        $c = $this->company('A');
        $this->user('ana@test.local', [$c->id => [true, []]]);
        $s = $this->login('ana@test.local');
        $rt = $s['refreshToken'] ?? null;
        $this->assertNotEmpty($rt, 'la respuesta de OTP debe incluir el refresh token (también va en cookie)');

        $new = $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $rt, 'returnRefreshToken' => true])->assertOk()->json();
        $this->assertNotSame($rt, $new['refreshToken']);
        // reutilizar el anterior revoca la sesión
        $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $rt])->assertStatus(401);
        $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $new['refreshToken']])->assertStatus(401);
    }

    public function test_password_policy(): void
    {
        $c = $this->company('A');
        $this->user('ana@test.local', [$c->id => [false, []]]);
        $s = $this->login('ana@test.local');
        $this->as($s)->postJson('/api/v1/auth/change-password', ['currentPassword' => self::PASS, 'newPassword' => 'corta'])->assertStatus(422);
        $this->as($s)->postJson('/api/v1/auth/change-password', ['currentPassword' => self::PASS, 'newPassword' => self::PASS])->assertStatus(422);
        $this->as($s)->postJson('/api/v1/auth/change-password', ['currentPassword' => self::PASS, 'newPassword' => 'Nueva*Clave2027'])->assertOk();
    }
}
