<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Auditoria;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Verificación en dos pasos (RF-1, RNF-S-1): la dueña/o vincula una app de autenticación
 * (Google o Microsoft Authenticator) escaneando o copiando el secreto, y confirma con un código.
 */
class SeguridadController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $secreto = null;
        if (! $user->mfa_activo) {
            // El secreto propuesto vive en la sesión hasta que se confirma con un código válido.
            $secreto = $request->session()->get('mfa_secreto_nuevo') ?? Totp::nuevoSecreto();
            $request->session()->put('mfa_secreto_nuevo', $secreto);
        }

        return view('admin.seguridad', [
            'user' => $user,
            'secreto' => $secreto,
            'uri' => $secreto ? Totp::uri($secreto, $user->email) : null,
            'obligatorio' => config('pos.mfa_obligatorio') && $user->rol === 'dueno',
        ]);
    }

    public function activar(Request $request)
    {
        $user = $request->user();
        $secreto = $request->session()->get('mfa_secreto_nuevo');
        if (! $secreto || ! Totp::verificar($secreto, (string) $request->input('codigo', ''))) {
            return back()->withErrors(['codigo' => 'El código no coincide. Revisa que la hora del teléfono sea automática.']);
        }

        $user->forceFill(['mfa_secreto' => $secreto, 'mfa_activo' => true])->save();
        $request->session()->forget('mfa_secreto_nuevo');
        Auditoria::registrar('mfa.activado', 'usuario', $user->id);

        return redirect()->route('admin.dashboard')->with('ok', 'Verificación en dos pasos activada. Desde ahora el ingreso pide el código de tu app.');
    }

    public function desactivar(Request $request)
    {
        $user = $request->user();
        if (config('pos.mfa_obligatorio') && $user->rol === 'dueno') {
            return back()->withErrors(['codigo' => 'Para la dueña/o la verificación en dos pasos es obligatoria.']);
        }
        if (! Hash::check((string) $request->input('password'), $user->password)) {
            return back()->withErrors(['password' => 'Clave incorrecta.']);
        }
        $user->forceFill(['mfa_secreto' => null, 'mfa_activo' => false])->save();
        Auditoria::registrar('mfa.desactivado', 'usuario', $user->id);

        return back()->with('ok', 'Verificación en dos pasos desactivada.');
    }
}
