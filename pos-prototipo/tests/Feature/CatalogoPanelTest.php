<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * E4 · Catálogo en el panel (RF-3.1 alta, RF-3.2 edición, RF-3.3 desactivación lógica)
 * y stock mínimo por producto y sede (RF-4).
 */
class CatalogoPanelTest extends TestCase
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

    private function nuevo(array $extra = []): array
    {
        return $extra + ['nombre' => 'Café en grano 250 g', 'sku' => 'CAFE-250', 'codigo_barras' => '7809999000011',
            'precio_clp' => 4990, 'costo_clp' => 3100];
    }

    private function tenant(int $n): int
    {
        return (int) DB::table('tenants')->where('slug', "negocio-$n")->value('id');
    }

    // RF-3.1 ─────────────────────────────────────────────────────

    public function test_alta_de_producto_queda_con_stock_cero_en_todas_las_sedes(): void
    {
        $this->como('dueno@negocio1.cl')->post('/admin/productos', $this->nuevo())
            ->assertRedirect('/admin/productos')->assertSessionHas('ok');

        $p = DB::table('productos')->where('sku', 'CAFE-250')->first();
        $this->assertSame($this->tenant(1), (int) $p->tenant_id);
        $this->assertSame(4990, (int) $p->precio_clp);
        $this->assertSame(3100, (int) $p->costo_clp);
        $stock = DB::table('stock_sede')->where('producto_id', $p->id)->pluck('cantidad');
        $this->assertCount(3, $stock);
        $this->assertSame([0, 0, 0], $stock->map(fn ($x) => (int) $x)->all());
        $this->assertTrue(DB::table('auditoria')->where('accion', 'producto.creado')->where('entidad_id', $p->id)->exists());
    }

    public function test_sku_duplicado_se_rechaza_e_indica_el_producto_existente(): void
    {
        $this->como('dueno@negocio1.cl')->post('/admin/productos', $this->nuevo(['sku' => 'N1-SKU-0001', 'codigo_barras' => null]))
            ->assertSessionHasErrors(['sku' => 'Ya existe un producto con ese SKU: «Arroz grado 1 1 kg» (N1-SKU-0001).']);
        $this->post('/admin/productos', $this->nuevo(['codigo_barras' => '7801000000001']))
            ->assertSessionHasErrors('codigo_barras');
        $this->assertFalse(DB::table('productos')->where('nombre', 'Café en grano 250 g')->exists());
    }

    public function test_el_mismo_sku_si_se_permite_en_otro_negocio(): void
    {
        // RB-6: la unicidad es dentro del negocio.
        $this->como('dueno@negocio2.cl')->post('/admin/productos', $this->nuevo(['sku' => 'N1-SKU-0001', 'codigo_barras' => '7801000000001']))
            ->assertSessionHasNoErrors();
    }

    public function test_precio_cero_o_con_decimales_se_rechaza(): void
    {
        $this->como('dueno@negocio1.cl')->post('/admin/productos', $this->nuevo(['precio_clp' => 0]))->assertSessionHasErrors('precio_clp');
        $this->post('/admin/productos', $this->nuevo(['precio_clp' => 1990.5]))->assertSessionHasErrors('precio_clp');
    }

    // RF-3.2 ─────────────────────────────────────────────────────

    public function test_encargado_edita_el_precio_pero_no_ve_ni_cambia_el_costo(): void
    {
        $p = DB::table('productos')->where('sku', 'N1-SKU-0001')->first();
        $this->como('encargado@negocio1.cl')->get("/admin/productos/{$p->id}/editar")->assertOk()->assertDontSee('costo_clp');

        $this->put("/admin/productos/{$p->id}", ['nombre' => $p->nombre, 'sku' => $p->sku, 'codigo_barras' => $p->codigo_barras,
            'precio_clp' => 1500, 'costo_clp' => 1])->assertRedirect('/admin/productos');

        $despues = DB::table('productos')->find($p->id);
        $this->assertSame(1500, (int) $despues->precio_clp);
        $this->assertSame((int) $p->costo_clp, (int) $despues->costo_clp); // el costo no cambió
        $audit = DB::table('auditoria')->where('accion', 'producto.editado')->where('entidad_id', $p->id)->first();
        $this->assertStringContainsString('"precio_clp":1500', $audit->detalle);
    }

    public function test_la_cajera_no_entra_al_catalogo(): void
    {
        $this->como('cajera@negocio1.cl')->get('/admin/productos')->assertRedirect('/admin/login');
    }

    public function test_no_se_edita_un_producto_de_otro_negocio(): void
    {
        $ajeno = DB::table('productos')->where('sku', 'N2-SKU-0001')->value('id');
        $this->como('dueno@negocio1.cl')->get("/admin/productos/$ajeno/editar")->assertNotFound();
        $this->post("/admin/productos/$ajeno/estado")->assertNotFound();
    }

    // RF-3.3 ─────────────────────────────────────────────────────

    public function test_producto_desactivado_no_se_vende_y_conserva_su_historial(): void
    {
        $p = DB::table('productos')->where('codigo_barras', '7801000000001')->first();
        $this->como('dueno@negocio1.cl')->post("/admin/productos/{$p->id}/estado")->assertSessionHas('ok');
        $this->assertFalse((bool) DB::table('productos')->where('id', $p->id)->value('activo'));
        $this->assertTrue(DB::table('productos')->where('id', $p->id)->exists()); // no se borra

        // En el POS ya no aparece al escanearlo.
        $centro = (int) DB::table('sedes')->where('tenant_id', $this->tenant(1))->where('codigo', 'CEN')->value('id');
        $token = $this->postJson('/api/pos/v1/login', ['user_login' => 'cajera@negocio1.cl', 'password' => 'secreto123',
            'ubicacion_id' => $centro])->json('data.token');
        $this->withToken($token)->withHeader('X-POS-Location-Id', (string) $centro)
            ->getJson('/api/pos/v1/productos?codigo_barras=7801000000001')->assertNotFound();

        // Y se puede reactivar.
        $this->como('dueno@negocio1.cl')->post("/admin/productos/{$p->id}/estado");
        $this->assertTrue((bool) DB::table('productos')->where('id', $p->id)->value('activo'));
        $this->assertSame(2, DB::table('auditoria')->whereIn('accion', ['producto.desactivado', 'producto.reactivado'])->count());
    }

    // RF-4 · stock mínimo por producto y sede ───────────────────

    public function test_stock_minimo_por_producto_y_sede_activa_la_alerta(): void
    {
        $centro = (int) DB::table('sedes')->where('tenant_id', $this->tenant(1))->where('codigo', 'CEN')->value('id');
        $p = DB::table('productos')->where('sku', 'N1-SKU-0002')->first(); // stock 1.000

        $this->como('dueno@negocio1.cl')->get("/admin/inventario?sede=$centro&bajo=1&q=N1-SKU-0002")
            ->assertDontSee('<span class="mono">N1-SKU-0002</span>', false); // la fila no aparece

        $this->post('/admin/inventario/minimo', ['sede_id' => $centro, 'producto_id' => $p->id, 'minimo' => 1200])->assertSessionHas('ok');
        $this->assertSame(1200, (int) DB::table('stock_sede')->where('sede_id', $centro)->where('producto_id', $p->id)->value('minimo'));
        $this->get("/admin/inventario?sede=$centro&bajo=1&q=N1-SKU-0002")->assertSee('<span class="mono">N1-SKU-0002</span>', false);
        $this->assertTrue(DB::table('auditoria')->where('accion', 'stock.minimo')->exists());
    }
}
