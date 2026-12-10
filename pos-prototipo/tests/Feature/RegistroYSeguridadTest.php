<?php

namespace Tests\Feature;

use App\Mail\ActivacionCuenta;
use App\Models\User;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * E4 · Alta de negocio con activación (RF-2.1), MFA TOTP de la dueña y bloqueo
 * de 15 minutos tras 5 intentos fallidos (RF-1, RNF-S-1).
 */
class RegistroYSeguridadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function registro(array $extra = []): array
    {
        return $extra + ['negocio' => 'Ferretería Los Andes', 'nombre' => 'Rosa Pérez', 'email' => 'rosa@losandes.cl',
            'password' => 'ferre2026', 'password_confirmation' => 'ferre2026', 'terminos' => '1'];
    }

    private function sede(string $codigo): int
    {
        return (int) DB::table('sedes')->join('tenants', 'tenants.id', '=', 'sedes.tenant_id')
            ->where('tenants.slug', 'negocio-1')->where('sedes.codigo', $codigo)->value('sedes.id');
    }

    // RF-2.1 · Alta de negocio ───────────────────────────────────

    public function test_registro_crea_el_negocio_y_la_duena_y_envia_la_activacion(): void
    {
        Mail::fake();
        $this->post('/registro', $this->registro())->assertRedirect('/registro/enviado');

        $t = DB::table('tenants')->where('nombre', 'Ferretería Los Andes')->first();
        $this->assertSame('ferreteria-los-andes', $t->slug);
        $this->assertSame(3, (int) $t->max_sedes);
        $this->assertNotNull($t->terminos_aceptados_en);
        $u = DB::table('users')->where('email', 'rosa@losandes.cl')->first();
        $this->assertSame('dueno', $u->rol);
        $this->assertSame((int) $t->id, (int) $u->tenant_id);
        $this->assertNull($u->email_verified_at);
        Mail::assertSent(ActivacionCuenta::class, fn ($m) => $m->hasTo('rosa@losandes.cl'));
        $this->assertTrue(DB::table('auditoria')->where('accion', 'negocio.registrado')->where('tenant_id', $t->id)->exists());
    }

    public function test_sin_activar_no_entra_y_con_el_enlace_si(): void
    {
        Mail::fake();
        $this->post('/registro', $this->registro());
        $this->post('/admin/login', ['email' => 'rosa@losandes.cl', 'password' => 'ferre2026'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $enlace = null;
        Mail::assertSent(ActivacionCuenta::class, function ($m) use (&$enlace) {
            $enlace = $m->enlace;

            return true;
        });
        $this->get($enlace)->assertRedirect('/admin/login');
        $this->assertNotNull(DB::table('users')->where('email', 'rosa@losandes.cl')->value('email_verified_at'));

        $this->post('/admin/login', ['email' => 'rosa@losandes.cl', 'password' => 'ferre2026'])->assertRedirect('/admin');
        // El negocio nuevo parte vacío y aislado: no ve sedes ni productos de otros.
        $this->get('/admin/sedes')->assertOk()->assertDontSee('Tienda Centro');
        $this->get('/admin/productos')->assertOk()->assertSee('No hay productos');
    }

    public function test_enlace_de_activacion_alterado_se_rechaza(): void
    {
        Mail::fake();
        $this->post('/registro', $this->registro());
        $id = DB::table('users')->where('email', 'rosa@losandes.cl')->value('id');
        $this->get("/registro/activar/$id/" . sha1('rosa@losandes.cl'))->assertForbidden(); // sin firma
    }

    public function test_registro_exige_terminos_y_no_repite_negocio_ni_correo(): void
    {
        $this->post('/registro', $this->registro(['terminos' => null]))->assertSessionHasErrors('terminos');
        $this->post('/registro', $this->registro(['negocio' => 'Negocio 1']))->assertSessionHasErrors('negocio');
        $this->post('/registro', $this->registro(['email' => 'dueno@negocio1.cl']))->assertSessionHasErrors('email');
        $this->post('/registro', $this->registro(['password_confirmation' => 'otra2026']))->assertSessionHasErrors('password');
        $this->assertSame(2, DB::table('tenants')->count());
    }

    // RF-1 · MFA ─────────────────────────────────────────────────

    private function activarMfa(): string
    {
        $duena = User::where('email', 'dueno@negocio1.cl')->first();
        $this->actingAs($duena)->get('/admin/seguridad')->assertOk()->assertSee('clave de configuración');
        $secreto = session('mfa_secreto_nuevo');
        $this->post('/admin/seguridad/activar', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->post('/admin/seguridad/activar', ['codigo' => Totp::codigo($secreto)])->assertRedirect('/admin');
        $this->post('/admin/salir');

        return $secreto;
    }

    public function test_con_mfa_el_panel_pide_el_codigo(): void
    {
        $secreto = $this->activarMfa();
        $fila = DB::table('users')->where('email', 'dueno@negocio1.cl')->first();
        $this->assertTrue((bool) $fila->mfa_activo);
        $this->assertNotSame($secreto, $fila->mfa_secreto); // guardado cifrado

        $this->post('/admin/login', ['email' => 'dueno@negocio1.cl', 'password' => 'secreto123'])->assertRedirect('/admin/login/codigo');
        $this->assertGuest();
        $this->post('/admin/login/codigo', ['codigo' => '123456'])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->post('/admin/login/codigo', ['codigo' => Totp::codigo($secreto)])->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->assertTrue(DB::table('auditoria')->where('accion', 'mfa.activado')->exists());
    }

    public function test_con_mfa_el_pos_pide_el_codigo_a_la_duena(): void
    {
        $secreto = $this->activarMfa();
        $centro = $this->sede('CEN');
        $base = ['user_login' => 'dueno@negocio1.cl', 'password' => 'secreto123', 'ubicacion_id' => $centro];

        $this->postJson('/api/pos/v1/login', $base)->assertStatus(401)->assertJsonPath('mfa_requerido', true);
        $this->postJson('/api/pos/v1/login', $base + ['codigo_mfa' => '999999'])->assertStatus(401);
        $this->postJson('/api/pos/v1/login', $base + ['codigo_mfa' => Totp::codigo($secreto)])->assertOk();
        // La cajera no usa MFA.
        $this->postJson('/api/pos/v1/login', ['user_login' => 'cajera@negocio1.cl', 'password' => 'secreto123', 'ubicacion_id' => $centro])->assertOk();
    }

    public function test_mfa_obligatorio_lleva_a_la_duena_a_configurarlo(): void
    {
        config(['pos.mfa_obligatorio' => true]);
        $this->actingAs(User::where('email', 'dueno@negocio1.cl')->first())->get('/admin')->assertRedirect('/admin/seguridad');
        $this->get('/admin/seguridad')->assertOk();
        // El encargado no está obligado.
        $this->actingAs(User::where('email', 'encargado@negocio1.cl')->first())->get('/admin')->assertOk();
    }

    // RF-1 · Bloqueo ─────────────────────────────────────────────

    public function test_cinco_intentos_fallidos_bloquean_15_minutos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'encargado@negocio1.cl', 'password' => 'mala'])->assertSessionHasErrors('email');
        }
        // Aunque ahora la clave sea correcta, la cuenta sigue bloqueada.
        $r = $this->post('/admin/login', ['email' => 'encargado@negocio1.cl', 'password' => 'secreto123']);
        $r->assertSessionHasErrors('email');
        $this->assertStringContainsString('bloqueada 15 min', session('errors')->first('email'));
        $this->assertGuest();
        $this->assertTrue(DB::table('auditoria')->where('accion', 'login.bloqueado')->exists());

        // Pasados 15 minutos se puede volver a entrar.
        $this->travel(16)->minutes();
        $this->post('/admin/login', ['email' => 'encargado@negocio1.cl', 'password' => 'secreto123'])->assertRedirect('/admin');
    }

    public function test_bloqueo_en_el_login_del_pos(): void
    {
        $centro = $this->sede('CEN');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/pos/v1/login', ['user_login' => 'cajera@negocio1.cl', 'password' => 'mala', 'ubicacion_id' => $centro])->assertStatus(401);
        }
        $this->postJson('/api/pos/v1/login', ['user_login' => 'cajera@negocio1.cl', 'password' => 'secreto123', 'ubicacion_id' => $centro])
            ->assertStatus(429);
    }
}
