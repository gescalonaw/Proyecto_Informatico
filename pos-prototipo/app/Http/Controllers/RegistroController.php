<?php

namespace App\Http\Controllers;

use App\Mail\ActivacionCuenta;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Alta de un negocio nuevo (RF-2.1): registro del negocio y de su dueña/o, aceptación de
 * términos y política de privacidad (§5.3), plan inicial con sus límites (RB-9) y correo de activación.
 * Después, la dueña crea sus sedes, usuarios y catálogo desde el panel (RF-2.2, 2.3, 3.1).
 */
class RegistroController extends Controller
{
    public function form()
    {
        return view('registro.form', ['version' => config('pos.terminos_version')]);
    }

    public function registrar(Request $request)
    {
        $clave = 'registro|' . $request->ip();
        if (RateLimiter::tooManyAttempts($clave, 10)) {
            return back()->withInput()->withErrors(['negocio' => 'Demasiados registros desde esta conexión; intenta más tarde.']);
        }
        RateLimiter::hit($clave, 3600);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $datos = $request->validate([
            'negocio' => ['required', 'string', 'min:3', 'max:120', Rule::unique('tenants', 'nombre')],
            'nombre' => 'required|string|max:120',
            'email' => 'required|email|max:160|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'terminos' => 'accepted',
        ], [
            'negocio.unique' => 'Ya hay un negocio registrado con ese nombre.',
            'email.unique' => 'Ese correo ya tiene una cuenta.',
            'terminos.accepted' => 'Debes aceptar los términos y la política de privacidad.',
            'password.confirmed' => 'Las claves no coinciden.',
        ]);

        [$tenant, $user] = DB::transaction(function () use ($datos) {
            $plan = config('pos.plan_inicial');
            $tenant = Tenant::create([
                'nombre' => $datos['negocio'],
                'slug' => self::slugUnico($datos['negocio']),
                'estado' => 'activo',
                'max_sedes' => $plan['max_sedes'],
                'max_usuarios' => $plan['max_usuarios'],
                'terminos_aceptados_en' => now(),
                'terminos_version' => config('pos.terminos_version'),
            ]);
            $user = new User();
            $user->forceFill([
                'tenant_id' => $tenant->id, 'name' => $datos['nombre'], 'email' => $datos['email'],
                'rol' => 'dueno', 'password' => $datos['password'], 'activo' => true,
            ])->save();

            return [$tenant, $user];
        });

        Auditoria::registrar('negocio.registrado', 'negocio', $tenant->id,
            ['nombre' => $tenant->nombre, 'slug' => $tenant->slug, 'terminos' => $tenant->terminos_version], $user->id, $tenant->id);
        Mail::to($user->email)->send(new ActivacionCuenta($user, $tenant));

        return redirect()->route('registro.enviado')->with('correo', $user->email);
    }

    public function enviado(Request $request)
    {
        return view('registro.enviado', ['correo' => $request->session()->get('correo')]);
    }

    public function activar(Request $request, int $user, string $hash)
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'El enlace de activación no es válido o venció.');
        }
        $u = User::findOrFail($user);
        if (! hash_equals(sha1($u->email), $hash)) {
            abort(403, 'El enlace de activación no es válido.');
        }

        if (! $u->email_verified_at) {
            $u->forceFill(['email_verified_at' => now()])->save();
            Auditoria::registrar('negocio.activado', 'usuario', $u->id, [], $u->id, $u->tenant_id);
        }

        return redirect()->route('admin.login')->with('ok', 'Cuenta activada. Ya puedes ingresar al panel.');
    }

    /** "Ferretería Los Andes" → ferreteria-los-andes (y -2, -3… si ya existe). */
    private static function slugUnico(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'negocio';
        $slug = $base;
        for ($i = 2; Tenant::where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
