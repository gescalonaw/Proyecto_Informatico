<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * E4 · Sedes (RF-2.2) y usuarios (RF-2.3) desde el panel, con los límites del plan (RB-9).
 */
class SedesUsuariosPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function como(string $email): self
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function tenant(int $n): int
    {
        return (int) DB::table('tenants')->where('slug', "negocio-$n")->value('id');
    }

    private function sede(int $n, string $codigo): int
    {
        return (int) DB::table('sedes')->where('tenant_id', $this->tenant($n))->where('codigo', $codigo)->value('id');
    }

    private function loginPos(string $email, int $sede, string $clave = 'secreto123')
    {
        return $this->postJson('/api/pos/v1/login', ['user_login' => $email, 'password' => $clave, 'ubicacion_id' => $sede]);
    }

    // RF-2.2 · Sedes ─────────────────────────────────────────────

    public function test_plan_de_3_sedes_completo_rechaza_la_cuarta(): void
    {
        // Criterio de aceptación del SRS: el seeder deja 3 sedes y el plan permite 3.
        $this->como('dueno@negocio1.cl')->post('/admin/sedes', ['nombre' => 'Tienda Norte', 'tipo' => 'tienda'])
            ->assertSessionHasErrors(['nombre' => 'Tu plan permite 3 sedes activas y ya las tienes. Desactiva una o cambia de plan.']);
        $this->assertSame(3, DB::table('sedes')->where('tenant_id', $this->tenant(1))->count());
    }

    public function test_crear_sede_deja_todos_los_productos_con_stock_cero(): void
    {
        DB::table('tenants')->where('id', $this->tenant(1))->update(['max_sedes' => 4]);
        $this->como('dueno@negocio1.cl')->post('/admin/sedes', ['nombre' => 'Tienda Norte', 'tipo' => 'tienda', 'codigo' => 'nor'])
            ->assertRedirect('/admin/sedes');

        $sede = DB::table('sedes')->where('nombre', 'Tienda Norte')->first();
        $this->assertSame('NOR', $sede->codigo);
        $this->assertSame(1000, DB::table('stock_sede')->where('sede_id', $sede->id)->count());
        $this->assertSame(0, (int) DB::table('stock_sede')->where('sede_id', $sede->id)->sum('cantidad'));

        // Aparece en el login del POS del negocio.
        $nombres = collect($this->getJson('/api/pos/v1/ubicaciones?negocio=negocio-1')->json('data.ubicaciones'))->pluck('nombre');
        $this->assertContains('Tienda Norte', $nombres);
        $this->assertTrue(DB::table('auditoria')->where('accion', 'sede.creada')->exists());
    }

    public function test_nombre_de_sede_repetido_se_rechaza(): void
    {
        DB::table('tenants')->where('id', $this->tenant(1))->update(['max_sedes' => 5]);
        $this->como('dueno@negocio1.cl')->post('/admin/sedes', ['nombre' => 'Tienda Centro', 'tipo' => 'tienda'])
            ->assertSessionHasErrors('nombre');
    }

    public function test_sede_desactivada_sale_del_login_y_no_deja_vender(): void
    {
        $mall = $this->sede(1, 'MALL');
        $token = $this->loginPos('cajera@negocio1.cl', $mall)->assertOk()->json('data.token');

        $this->como('dueno@negocio1.cl')->post("/admin/sedes/$mall/estado")->assertSessionHas('ok');

        $nombres = collect($this->getJson('/api/pos/v1/ubicaciones?negocio=negocio-1')->json('data.ubicaciones'))->pluck('nombre')->all();
        $this->assertSame(['Tienda Centro'], $nombres);
        $this->loginPos('cajera@negocio1.cl', $mall)->assertStatus(403);
        // La sesión que ya estaba abierta en esa sede también queda sin acceso.
        $this->withToken($token)->withHeader('X-POS-Location-Id', (string) $mall)->getJson('/api/pos/v1/caja-abierta')->assertStatus(403);
        $this->assertTrue(DB::table('sedes')->where('id', $mall)->exists()); // no se borra
    }

    public function test_no_se_desactiva_una_sede_con_caja_abierta(): void
    {
        $centro = $this->sede(1, 'CEN');
        $this->artisan('poc:caja', ['sede' => $centro]);
        $this->como('dueno@negocio1.cl')->post("/admin/sedes/$centro/estado")->assertSessionHasErrors('sede');
        $this->assertTrue((bool) DB::table('sedes')->where('id', $centro)->value('activa'));
    }

    public function test_solo_la_duena_administra_sedes_y_usuarios(): void
    {
        $this->como('encargado@negocio1.cl')->get('/admin/sedes')->assertForbidden();
        $this->get('/admin/usuarios')->assertForbidden();
        $this->get('/admin/auditoria')->assertForbidden();
        $this->como('dueno@negocio1.cl')->get('/admin/sedes')->assertOk()->assertSee('Tienda Mall');
    }

    public function test_la_duena_no_ve_ni_toca_sedes_de_otro_negocio(): void
    {
        $ajena = $this->sede(2, 'CEN');
        $this->como('dueno@negocio1.cl')->get("/admin/sedes/$ajena/editar")->assertNotFound();
        $this->post("/admin/sedes/$ajena/estado")->assertNotFound();
    }

    // RF-2.3 · Usuarios ──────────────────────────────────────────

    public function test_crear_cajera_asignada_a_una_sede_y_entrar_al_pos(): void
    {
        $centro = $this->sede(1, 'CEN');
        $this->como('dueno@negocio1.cl')->post('/admin/usuarios', ['name' => 'Cajera Carla', 'email' => 'Carla@Negocio1.cl',
            'rol' => 'cajera', 'password' => 'clave2026', 'sedes' => [$centro]])->assertRedirect('/admin/usuarios');

        $u = DB::table('users')->where('email', 'carla@negocio1.cl')->first();
        $this->assertSame($this->tenant(1), (int) $u->tenant_id);
        $this->assertNotSame('clave2026', $u->password); // se guarda el hash, no la clave
        $this->loginPos('carla@negocio1.cl', $centro, 'clave2026')->assertOk();
        $this->loginPos('carla@negocio1.cl', $this->sede(1, 'MALL'), 'clave2026')->assertStatus(403); // no asignada
        $this->assertTrue(DB::table('auditoria')->where('accion', 'usuario.creado')->where('entidad_id', $u->id)->exists());
    }

    public function test_cajera_sin_sede_correo_repetido_o_clave_debil_se_rechazan(): void
    {
        $this->como('dueno@negocio1.cl')->post('/admin/usuarios', ['name' => 'X', 'email' => 'x@negocio1.cl', 'rol' => 'cajera', 'password' => 'clave2026'])
            ->assertSessionHasErrors('sedes');
        $this->post('/admin/usuarios', ['name' => 'X', 'email' => 'cajera@negocio2.cl', 'rol' => 'encargado', 'password' => 'clave2026'])
            ->assertSessionHasErrors('email');
        $this->post('/admin/usuarios', ['name' => 'X', 'email' => 'x@negocio1.cl', 'rol' => 'encargado', 'password' => '123'])
            ->assertSessionHasErrors('password');
    }

    public function test_limite_de_usuarios_del_plan(): void
    {
        DB::table('tenants')->where('id', $this->tenant(1))->update(['max_usuarios' => 4]); // ya hay 4
        $this->como('dueno@negocio1.cl')->post('/admin/usuarios', ['name' => 'Otro', 'email' => 'otro@negocio1.cl',
            'rol' => 'encargado', 'password' => 'clave2026'])->assertSessionHasErrors('email');
        $this->assertFalse(DB::table('users')->where('email', 'otro@negocio1.cl')->exists());
    }

    public function test_usuario_desactivado_no_entra_y_pierde_su_sesion(): void
    {
        $centro = $this->sede(1, 'CEN');
        $token = $this->loginPos('cajera2@negocio1.cl', $centro)->assertOk()->json('data.token');
        $id = (int) DB::table('users')->where('email', 'cajera2@negocio1.cl')->value('id');

        $this->como('dueno@negocio1.cl')->post("/admin/usuarios/$id/estado")->assertSessionHas('ok');

        $this->withToken($token)->withHeader('X-POS-Location-Id', (string) $centro)->getJson('/api/pos/v1/caja-abierta')->assertStatus(401);
        $this->loginPos('cajera2@negocio1.cl', $centro)->assertStatus(401);
        // Ya no aparece para el cambio de cajera.
        $otro = $this->loginPos('cajera@negocio1.cl', $centro)->json('data.token');
        $nombres = collect($this->withToken($otro)->withHeader('X-POS-Location-Id', (string) $centro)
            ->getJson('/api/pos/v1/cajeras')->json('data.cajeras'))->pluck('nombre');
        $this->assertNotContains('Cajera Bea 1', $nombres);
    }

    public function test_encargado_desactivado_no_entra_al_panel(): void
    {
        $id = (int) DB::table('users')->where('email', 'encargado@negocio1.cl')->value('id');
        $this->como('dueno@negocio1.cl')->post("/admin/usuarios/$id/estado");
        $this->post('/admin/salir');
        $this->post('/admin/login', ['email' => 'encargado@negocio1.cl', 'password' => 'secreto123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_la_duena_no_se_desactiva_ni_se_quita_el_rol(): void
    {
        $yo = User::where('email', 'dueno@negocio1.cl')->first();
        $this->actingAs($yo)->post("/admin/usuarios/{$yo->id}/estado")->assertSessionHasErrors('usuario');
        $this->put("/admin/usuarios/{$yo->id}", ['name' => $yo->name, 'email' => $yo->email, 'rol' => 'encargado'])
            ->assertSessionHasErrors('rol');
    }

    public function test_cambiar_rol_y_sedes_de_un_usuario(): void
    {
        $id = (int) DB::table('users')->where('email', 'cajera2@negocio1.cl')->value('id');
        $mall = $this->sede(1, 'MALL');
        $this->como('dueno@negocio1.cl')->put("/admin/usuarios/$id", ['name' => 'Bea', 'email' => 'cajera2@negocio1.cl',
            'rol' => 'cajera', 'sedes' => [$mall]])->assertRedirect('/admin/usuarios');
        $this->assertSame([$mall], DB::table('sede_user')->where('user_id', $id)->pluck('sede_id')->map(fn ($x) => (int) $x)->all());

        // Una sede de otro negocio se ignora.
        $this->put("/admin/usuarios/$id", ['name' => 'Bea', 'email' => 'cajera2@negocio1.cl', 'rol' => 'cajera',
            'sedes' => [$mall, $this->sede(2, 'CEN')]]);
        $this->assertSame([$mall], DB::table('sede_user')->where('user_id', $id)->pluck('sede_id')->map(fn ($x) => (int) $x)->all());
    }

    public function test_no_se_edita_un_usuario_de_otro_negocio(): void
    {
        $ajeno = (int) DB::table('users')->where('email', 'cajera@negocio2.cl')->value('id');
        $this->como('dueno@negocio1.cl')->get("/admin/usuarios/$ajeno/editar")->assertNotFound();
        $this->post("/admin/usuarios/$ajeno/estado")->assertNotFound();
    }

    public function test_todas_las_pantallas_nuevas_cargan(): void
    {
        $this->como('dueno@negocio1.cl');
        $id = (int) DB::table('users')->where('email', 'cajera@negocio1.cl')->value('id');
        $sede = $this->sede(1, 'CEN');
        foreach (['/admin/productos', '/admin/productos/nuevo', '/admin/sedes', '/admin/sedes/nueva', "/admin/sedes/$sede/editar",
                  '/admin/usuarios', '/admin/usuarios/nuevo', "/admin/usuarios/$id/editar", '/admin/configuracion',
                  '/admin/auditoria', '/admin/seguridad', '/admin', '/admin/inventario', '/registro'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
