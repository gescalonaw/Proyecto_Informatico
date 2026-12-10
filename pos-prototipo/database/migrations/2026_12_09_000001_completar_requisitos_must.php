<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E4 · Requisitos Must que faltaban.
 *
 * - tenants: límites del plan (RB-9), umbral de descuadre (RB-4) y aceptación de términos (§5.3).
 * - sedes.activa: una sede con ventas no se borra, se desactiva (RF-2.2).
 * - users.activo y MFA TOTP de la dueña (RF-1, RNF-S-1).
 * - stock_sede.minimo: alerta de stock mínimo por producto y sede (RF-4).
 * - auditoria: registro de solo agregado de los eventos críticos (RF-13, RNF-S-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->unsignedInteger('max_sedes')->default(3);
            $t->unsignedInteger('max_usuarios')->default(8);
            $t->unsignedBigInteger('umbral_descuadre_clp')->default(500);
            $t->timestamp('terminos_aceptados_en')->nullable();
            $t->string('terminos_version', 20)->nullable();
        });

        Schema::table('sedes', function (Blueprint $t) {
            $t->boolean('activa')->default(true);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('activo')->default(true);
            $t->text('mfa_secreto')->nullable();   // cifrado con la APP_KEY (cast encrypted)
            $t->boolean('mfa_activo')->default(false);
        });

        Schema::table('stock_sede', function (Blueprint $t) {
            $t->unsignedInteger('minimo')->default(5);
        });

        Schema::create('auditoria', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('accion', 60);
            $t->string('entidad', 40)->nullable();
            $t->unsignedBigInteger('entidad_id')->nullable();
            $t->text('detalle')->nullable(); // JSON
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        Schema::table('stock_sede', fn (Blueprint $t) => $t->dropColumn('minimo'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['activo', 'mfa_secreto', 'mfa_activo']));
        Schema::table('sedes', fn (Blueprint $t) => $t->dropColumn('activa'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(
            ['max_sedes', 'max_usuarios', 'umbral_descuadre_clp', 'terminos_aceptados_en', 'terminos_version']));
    }
};
