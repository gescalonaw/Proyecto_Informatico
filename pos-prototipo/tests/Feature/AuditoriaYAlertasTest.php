<?php

namespace Tests\Feature;

use App\Mail\AlertaDescuadre;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * E4 · Auditoría (RF-13), alerta de descuadre por correo (RF-6, RB-4) y exportación a CSV (RF-10).
 */
class AuditoriaYAlertasTest extends TestCase
{
    use RefreshDatabase;

    private int $centro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->centro = (int) DB::table('sedes')->join('tenants', 'tenants.id', '=', 'sedes.tenant_id')
            ->where('tenants.slug', 'negocio-1')->where('sedes.codigo', 'CEN')->value('sedes.id');
    }

    private function pos(string $email): self
    {
        $token = $this->postJson('/api/pos/v1/login', ['user_login' => $email, 'password' => 'secreto123', 'ubicacion_id' => $this->centro])
            ->assertOk()->json('data.token');

        return $this->withToken($token)->withHeader('X-POS-Location-Id', (string) $this->centro);
    }

    /** Abre caja con 20.000, vende 1 unidad en efectivo y cierra contando $contado. */
    private function turnoCompleto(int $contado): void
    {
        $p = DB::table('productos')->where('codigo_barras', '7801000000001')->first(); // $1.000
        $this->pos('cajera@negocio1.cl')->postJson('/api/pos/v1/apertura-caja', ['efectivo_inicial' => 20000])->assertCreated();
        $this->pos('cajera@negocio1.cl')->postJson('/api/pos/v1/venta', ['items' => [['producto_id' => $p->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => $p->precio_clp]]])->assertCreated();
        $this->pos('cajera@negocio1.cl')->postJson('/api/pos/v1/cierre-caja', ['efectivo_real' => $contado])->assertOk();
    }

    // RF-13 · Auditoría ──────────────────────────────────────────

    public function test_eventos_criticos_quedan_registrados_con_quien_y_cuando(): void
    {
        Mail::fake();
        $this->turnoCompleto(21000);
        $cajera = (int) DB::table('users')->where('email', 'cajera@negocio1.cl')->value('id');
        $tenant = (int) DB::table('tenants')->where('slug', 'negocio-1')->value('id');

        foreach (['login.ok', 'caja.abierta', 'venta.registrada', 'caja.cerrada'] as $accion) {
            $fila = DB::table('auditoria')->where('accion', $accion)->first();
            $this->assertNotNull($fila, "Falta el evento $accion");
            $this->assertSame($cajera, (int) $fila->user_id);
            $this->assertSame($tenant, (int) $fila->tenant_id);
            $this->assertNotNull($fila->created_at);
        }
        $this->assertStringContainsString('"referencia":"VTA-', DB::table('auditoria')->where('accion', 'venta.registrada')->value('detalle'));

        // Criterio del SRS: un ajuste de stock deja un registro con usuario, hora y detalle.
        $p = DB::table('productos')->where('sku', 'N1-SKU-0003')->value('id');
        $this->actingAs(User::where('email', 'encargado@negocio1.cl')->first())->post('/admin/inventario/ajustar',
            ['sede_id' => $this->centro, 'producto_id' => $p, 'tipo' => 'salida', 'cantidad' => 3, 'motivo' => 'merma']);
        $ajuste = DB::table('auditoria')->where('accion', 'stock.ajuste')->first();
        $this->assertStringContainsString('"motivo":"merma"', $ajuste->detalle);
    }

    public function test_intento_fallido_queda_registrado(): void
    {
        $this->postJson('/api/pos/v1/login', ['user_login' => 'cajera@negocio1.cl', 'password' => 'mala', 'ubicacion_id' => $this->centro]);
        $this->assertTrue(DB::table('auditoria')->where('accion', 'login.fallido')->exists());
    }

    public function test_la_duena_ve_solo_la_auditoria_de_su_negocio(): void
    {
        Mail::fake();
        $this->turnoCompleto(21000);
        $this->actingAs(User::where('email', 'dueno@negocio1.cl')->first())->get('/admin/auditoria')
            ->assertOk()->assertSee('Apertura de caja')->assertSee('Cajera Ana 1');
        $this->actingAs(User::where('email', 'dueno@negocio2.cl')->first())->get('/admin/auditoria')
            ->assertOk()->assertDontSee('Apertura de caja')->assertDontSee('Cajera Ana 1');
    }

    // RF-6 · Alerta de descuadre ─────────────────────────────────

    public function test_descuadre_sobre_el_umbral_avisa_a_duena_y_encargado(): void
    {
        Mail::fake();
        $this->turnoCompleto(20000); // esperado 21.000 → faltan 1.000 (umbral 500)
        Mail::assertSent(AlertaDescuadre::class, fn ($m) => $m->hasTo('dueno@negocio1.cl') && $m->hasTo('encargado@negocio1.cl')
            && ! $m->hasTo('cajera@negocio1.cl'));
        $this->assertTrue(DB::table('auditoria')->where('accion', 'caja.alerta_descuadre')->exists());
    }

    public function test_descuadre_bajo_el_umbral_no_avisa(): void
    {
        Mail::fake();
        $this->turnoCompleto(20700); // faltan 300
        Mail::assertNothingSent();
    }

    public function test_el_umbral_es_configurable_por_la_duena(): void
    {
        Mail::fake();
        $this->actingAs(User::where('email', 'dueno@negocio1.cl')->first())
            ->post('/admin/configuracion', ['umbral_descuadre_clp' => 2000])->assertSessionHas('ok');
        $this->turnoCompleto(20000); // faltan 1.000 < 2.000
        Mail::assertNothingSent();
        $this->actingAs(User::where('email', 'encargado@negocio1.cl')->first())->get('/admin/configuracion')->assertForbidden();
    }

    // RF-10 · Exportación CSV ────────────────────────────────────

    public function test_exportar_ventas_del_periodo_a_csv(): void
    {
        Mail::fake();
        $this->turnoCompleto(21000);
        $r = $this->actingAs(User::where('email', 'encargado@negocio1.cl')->first())->get('/admin/reportes/ventas.csv?periodo=hoy');
        $r->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $csv = $r->streamedContent();
        $lineas = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(2, $lineas); // encabezado + 1 venta
        $this->assertStringContainsString('Referencia;Sede;Cajera', $lineas[0]);
        $this->assertStringContainsString(';"Tienda Centro";"Cajera Ana 1";1000;0;1000;1000;0;0;0', $lineas[1]);

        // El otro negocio exporta un archivo sin ventas.
        $otro = $this->actingAs(User::where('email', 'dueno@negocio2.cl')->first())->get('/admin/reportes/ventas.csv?periodo=hoy')->streamedContent();
        $this->assertCount(1, array_filter(explode("\n", trim($otro))));
    }
}
