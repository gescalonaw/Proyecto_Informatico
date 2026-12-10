<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Controller;
use App\Models\Sede;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\ClaveRelleno;
use App\Support\PosRespuesta;
use App\Support\Totp;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * POST /api/pos/v1/login
     * Pantalla del plugin: {user_login, password, ubicacion_id}.  Scripts de la PoC: {email, password}.
     * Respuesta: {success, data:{token, token_expiry, user_id, ubicacion_id, rol, nombre_usuario}}
     */
    public function login(Request $request)
    {
        TenantContext::set(null);

        $email = Str::lower(trim((string) ($request->input('user_login') ?? $request->input('email') ?? '')));
        $password = (string) $request->input('password', '');
        $sedeId = (int) $request->input('ubicacion_id', 0);

        if ($email === '' || $password === '') {
            return PosRespuesta::error('Usuario y contraseña son requeridos.', 422);
        }

        $clave = 'login:' . $email . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($clave, config('pos.intentos_login'))) {
            return PosRespuesta::error(LoginController::mensajeBloqueo($clave), 429);
        }

        $user = User::where('email', $email)->first();
        $ok = Hash::check($password, $user?->password ?? ClaveRelleno::HASH);
        if (! $user || ! $ok || $user->activo === false) {
            LoginController::fallo($clave, $user, 'pos');
            return PosRespuesta::error('Credenciales incorrectas.', 401);
        }

        $sede = null;
        if ($sedeId) {
            $sede = Sede::find($sedeId);
            if (! $sede || ! $sede->permiteA($user)) {
                LoginController::fallo($clave, $user, 'pos');
                return PosRespuesta::error('No tienes acceso a esta sede.', 403);
            }
        }

        // RF-1: la dueña con MFA activado también confirma con su código en la pantalla POS.
        if ($user->rol === 'dueno' && $user->mfa_activo) {
            $codigo = (string) $request->input('codigo_mfa', '');
            if ($codigo === '') {
                return PosRespuesta::error('Ingresa el código de tu app de verificación.', 401, ['mfa_requerido' => true]);
            }
            if (! Totp::verificar((string) $user->mfa_secreto, $codigo)) {
                LoginController::fallo($clave, $user, 'pos-mfa');
                return PosRespuesta::error('Código de verificación incorrecto.', 401, ['mfa_requerido' => true]);
            }
        }
        RateLimiter::clear($clave);

        TenantContext::set((int) $user->tenant_id);
        Auditoria::registrar('login.ok', 'usuario', $user->id, ['canal' => 'pos', 'sede_id' => $sede?->id], $user->id, $user->tenant_id);

        $t = self::emitirToken($user);

        return PosRespuesta::ok([
            'token' => $t['token'],
            'token_expiry' => $t['expira_ts'],
            'user_id' => $user->id,
            'ubicacion_id' => $sede?->id,
            'rol' => $user->rol,
            'nombre_usuario' => $user->name,
        ], 'Sesión iniciada correctamente.');
    }

    /** Crea un token opaco de 8 h y devuelve el texto plano una sola vez (en la BD queda solo el hash). */
    public static function emitirToken(User $user): array
    {
        $token = Str::random(48); // solo letras y números (lección del plugin)
        $expira = now()->addHours(8);
        DB::table('pos_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expira_en' => $expira,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['token' => $token, 'expira_en' => $expira->toIso8601String(), 'expira_ts' => $expira->getTimestamp()];
    }
}
