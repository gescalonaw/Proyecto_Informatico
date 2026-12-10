<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Ingreso al panel (RF-1): clave, bloqueo de 15 min tras 5 fallos y, si la dueña tiene
 * MFA activado, un segundo paso con el código TOTP de su teléfono.
 */
class LoginController extends Controller
{
    public function form()
    {
        return Auth::check() && in_array(Auth::user()->rol, ['dueno', 'encargado'], true)
            ? redirect()->route('admin.dashboard')
            : view('admin.login');
    }

    public function login(Request $request)
    {
        $datos = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $email = Str::lower(trim($datos['email']));
        $clave = 'admin:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($clave, config('pos.intentos_login'))) {
            return back()->withErrors(['email' => self::mensajeBloqueo($clave)])->onlyInput('email');
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! Hash::check($datos['password'], $user->password) || $user->activo === false) {
            self::fallo($clave, $user, 'panel');

            return back()->withErrors(['email' => 'Credenciales incorrectas.'])->onlyInput('email');
        }
        if (! in_array($user->rol, ['dueno', 'encargado'], true)) {
            return back()->withErrors(['email' => 'El panel es solo para dueño/a y encargado/a. Las cajeras usan la pantalla POS.'])->onlyInput('email');
        }
        if (! $user->email_verified_at) {
            return back()->withErrors(['email' => 'Tu cuenta aún no está activada: revisa el correo de activación.'])->onlyInput('email');
        }

        RateLimiter::clear($clave);

        // Segundo factor: la dueña con MFA activado confirma con el código de su app.
        if ($user->rol === 'dueno' && $user->mfa_activo) {
            $request->session()->put('mfa_pendiente', $user->id);

            return redirect()->route('admin.mfa');
        }

        return $this->iniciar($request, $user);
    }

    public function mfaForm(Request $request)
    {
        return $request->session()->has('mfa_pendiente') ? view('admin.mfa') : redirect()->route('admin.login');
    }

    public function mfa(Request $request)
    {
        $id = $request->session()->get('mfa_pendiente');
        $user = $id ? User::find($id) : null;
        if (! $user) {
            return redirect()->route('admin.login');
        }

        $clave = 'mfa:' . $user->id . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($clave, config('pos.intentos_login'))) {
            $request->session()->forget('mfa_pendiente');

            return redirect()->route('admin.login')->withErrors(['email' => self::mensajeBloqueo($clave)]);
        }

        $codigo = (string) $request->input('codigo', '');
        if (! $user->mfa_secreto || ! Totp::verificar($user->mfa_secreto, $codigo)) {
            RateLimiter::hit($clave, config('pos.bloqueo_minutos') * 60);
            Auditoria::registrar('mfa.fallido', 'usuario', $user->id, [], $user->id, $user->tenant_id);

            return back()->withErrors(['codigo' => 'Código incorrecto. Revisa la hora del teléfono e intenta de nuevo.']);
        }

        RateLimiter::clear($clave);
        $request->session()->forget('mfa_pendiente');

        return $this->iniciar($request, $user, true);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function iniciar(Request $request, User $user, bool $conMfa = false)
    {
        Auth::login($user);
        $request->session()->regenerate();
        Auditoria::registrar('login.ok', 'usuario', $user->id, ['canal' => 'panel', 'mfa' => $conMfa]);

        return redirect()->intended(route('admin.dashboard'));
    }

    /** Registra el intento fallido y, si con él se llega al límite, el bloqueo. */
    public static function fallo(string $clave, ?User $user, string $canal): void
    {
        RateLimiter::hit($clave, config('pos.bloqueo_minutos') * 60);
        $bloqueado = RateLimiter::tooManyAttempts($clave, config('pos.intentos_login'));
        Auditoria::registrar($bloqueado ? 'login.bloqueado' : 'login.fallido', 'usuario', $user?->id,
            ['canal' => $canal], $user?->id, $user?->tenant_id);
    }

    public static function mensajeBloqueo(string $clave): string
    {
        $min = max(1, (int) ceil(RateLimiter::availableIn($clave) / 60));

        return "Demasiados intentos fallidos. La cuenta queda bloqueada $min min.";
    }
}
