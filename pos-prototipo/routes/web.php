<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

// Pantalla POS reciclada del plugin. Cada negocio entra por su URL: /pos/negocio-1
Route::get('/', fn () => redirect('/pos/negocio-1'));

Route::get('/pos/{negocio}', function (string $negocio) {
    $tenant = Tenant::where('slug', $negocio)->where('estado', 'activo')->firstOrFail();

    return view('pos', ['tenant' => $tenant]);
})->where('negocio', '[a-z0-9\-]+');

// ── Alta de un negocio nuevo (RF-2.1) ────────────────────────────
Route::get('/registro', [\App\Http\Controllers\RegistroController::class, 'form'])->name('registro');
Route::post('/registro', [\App\Http\Controllers\RegistroController::class, 'registrar'])->name('registro.post');
Route::get('/registro/enviado', [\App\Http\Controllers\RegistroController::class, 'enviado'])->name('registro.enviado');
Route::get('/registro/activar/{user}/{hash}', [\App\Http\Controllers\RegistroController::class, 'activar'])
    ->whereNumber('user')->name('registro.activar');

// ── Panel de administración (dueño/a y encargado/a) ──────────────
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [\App\Http\Controllers\Admin\LoginController::class, 'form'])->name('login');
    Route::post('login', [\App\Http\Controllers\Admin\LoginController::class, 'login'])->name('login.post');
    Route::post('salir', [\App\Http\Controllers\Admin\LoginController::class, 'logout'])->name('logout');
    Route::get('login/codigo', [\App\Http\Controllers\Admin\LoginController::class, 'mfaForm'])->name('mfa');
    Route::post('login/codigo', [\App\Http\Controllers\Admin\LoginController::class, 'mfa'])->name('mfa.post');

    Route::middleware('pos.admin')->group(function () {
        Route::get('/', \App\Http\Controllers\Admin\DashboardController::class)->name('dashboard');
        Route::get('cierres', [\App\Http\Controllers\Admin\CierreController::class, 'index'])->name('cierres');
        Route::get('cierres/{id}', [\App\Http\Controllers\Admin\CierreController::class, 'show'])->whereNumber('id')->name('cierres.show');
        Route::get('inventario', [\App\Http\Controllers\Admin\InventarioController::class, 'index'])->name('inventario');
        Route::post('inventario/ajustar', [\App\Http\Controllers\Admin\InventarioController::class, 'ajustar'])->name('inventario.ajustar');
        Route::post('inventario/minimo', [\App\Http\Controllers\Admin\InventarioController::class, 'minimo'])->name('inventario.minimo');
        Route::get('reportes/ventas.csv', [\App\Http\Controllers\Admin\ReporteController::class, 'ventasCsv'])->name('reportes.ventas');

        // Catálogo (RF-3.1–3.3): dueña/o y encargado/a.
        Route::get('productos', [\App\Http\Controllers\Admin\ProductoController::class, 'index'])->name('productos');
        Route::get('productos/nuevo', [\App\Http\Controllers\Admin\ProductoController::class, 'create'])->name('productos.create');
        Route::post('productos', [\App\Http\Controllers\Admin\ProductoController::class, 'store'])->name('productos.store');
        Route::get('productos/{id}/editar', [\App\Http\Controllers\Admin\ProductoController::class, 'edit'])->whereNumber('id')->name('productos.edit');
        Route::put('productos/{id}', [\App\Http\Controllers\Admin\ProductoController::class, 'update'])->whereNumber('id')->name('productos.update');
        Route::post('productos/{id}/estado', [\App\Http\Controllers\Admin\ProductoController::class, 'estado'])->whereNumber('id')->name('productos.estado');

        // Seguridad de la propia cuenta (MFA, RF-1).
        Route::get('seguridad', [\App\Http\Controllers\Admin\SeguridadController::class, 'index'])->name('seguridad');
        Route::post('seguridad/activar', [\App\Http\Controllers\Admin\SeguridadController::class, 'activar'])->name('seguridad.activar');
        Route::post('seguridad/desactivar', [\App\Http\Controllers\Admin\SeguridadController::class, 'desactivar'])->name('seguridad.desactivar');

        // Solo la dueña/o: sedes (RF-2.2), usuarios (RF-2.3), configuración y auditoría (RF-13).
        Route::middleware('pos.duena')->group(function () {
            Route::get('sedes', [\App\Http\Controllers\Admin\SedeController::class, 'index'])->name('sedes');
            Route::get('sedes/nueva', [\App\Http\Controllers\Admin\SedeController::class, 'create'])->name('sedes.create');
            Route::post('sedes', [\App\Http\Controllers\Admin\SedeController::class, 'store'])->name('sedes.store');
            Route::get('sedes/{id}/editar', [\App\Http\Controllers\Admin\SedeController::class, 'edit'])->whereNumber('id')->name('sedes.edit');
            Route::put('sedes/{id}', [\App\Http\Controllers\Admin\SedeController::class, 'update'])->whereNumber('id')->name('sedes.update');
            Route::post('sedes/{id}/estado', [\App\Http\Controllers\Admin\SedeController::class, 'estado'])->whereNumber('id')->name('sedes.estado');

            Route::get('usuarios', [\App\Http\Controllers\Admin\UsuarioController::class, 'index'])->name('usuarios');
            Route::get('usuarios/nuevo', [\App\Http\Controllers\Admin\UsuarioController::class, 'create'])->name('usuarios.create');
            Route::post('usuarios', [\App\Http\Controllers\Admin\UsuarioController::class, 'store'])->name('usuarios.store');
            Route::get('usuarios/{id}/editar', [\App\Http\Controllers\Admin\UsuarioController::class, 'edit'])->whereNumber('id')->name('usuarios.edit');
            Route::put('usuarios/{id}', [\App\Http\Controllers\Admin\UsuarioController::class, 'update'])->whereNumber('id')->name('usuarios.update');
            Route::post('usuarios/{id}/estado', [\App\Http\Controllers\Admin\UsuarioController::class, 'estado'])->whereNumber('id')->name('usuarios.estado');

            Route::get('configuracion', [\App\Http\Controllers\Admin\ConfiguracionController::class, 'index'])->name('configuracion');
            Route::post('configuracion', [\App\Http\Controllers\Admin\ConfiguracionController::class, 'guardar'])->name('configuracion.guardar');
            Route::get('auditoria', [\App\Http\Controllers\Admin\AuditoriaController::class, 'index'])->name('auditoria');
        });
    });
});
