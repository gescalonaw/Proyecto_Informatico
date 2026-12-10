<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Usuarios del negocio (RF-2.3): la dueña/o crea cuentas, les asigna rol (dueño, encargado, cajera)
 * y, a las cajeras, las sedes donde pueden trabajar. Dentro del límite del plan (RB-9).
 * Un usuario no se borra (sus ventas lo referencian): se desactiva y ya no puede entrar.
 */
class UsuarioController extends Controller
{
    private const ROLES = ['dueno' => 'Dueña/o', 'encargado' => 'Encargado/a', 'cajera' => 'Cajera/o'];

    public function index(Request $request)
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        $usuarios = User::where('tenant_id', $tenant->id)->orderByDesc('activo')->orderBy('name')->get();
        $asignaciones = DB::table('sede_user')->join('sedes', 'sedes.id', '=', 'sede_user.sede_id')
            ->where('sede_user.tenant_id', $tenant->id)->get(['sede_user.user_id', 'sedes.nombre'])
            ->groupBy('user_id')->map(fn ($g) => $g->pluck('nombre')->join(', '));

        return view('admin.usuarios.index', [
            'usuarios' => $usuarios, 'asignaciones' => $asignaciones, 'roles' => self::ROLES, 'tenant' => $tenant,
            'activos' => $usuarios->where('activo', true)->count(),
        ]);
    }

    public function create()
    {
        return view('admin.usuarios.form', [
            'usuario' => new User(['rol' => 'cajera', 'activo' => true]), 'roles' => self::ROLES,
            'sedes' => Sede::where('activa', true)->orderBy('nombre')->get(), 'asignadas' => [],
        ]);
    }

    public function store(Request $request)
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        $datos = $this->validar($request, null);

        if (User::where('tenant_id', $tenant->id)->where('activo', true)->count() >= (int) $tenant->max_usuarios) {
            return back()->withInput()->withErrors(['email' =>
                "Tu plan permite {$tenant->max_usuarios} usuarios activos y ya los tienes. Desactiva uno o cambia de plan."]);
        }

        $usuario = DB::transaction(function () use ($datos, $tenant) {
            $u = new User();
            $u->forceFill([
                'tenant_id' => $tenant->id, 'name' => $datos['name'], 'email' => $datos['email'],
                'rol' => $datos['rol'], 'password' => $datos['password'], 'activo' => true,
                // Lo crea la dueña con una clave inicial: no necesita activar por correo.
                'email_verified_at' => now(),
            ])->save();
            $this->asignarSedes($u, $datos['sedes'] ?? []);

            return $u;
        });

        Auditoria::registrar('usuario.creado', 'usuario', $usuario->id,
            ['email' => $usuario->email, 'rol' => $usuario->rol, 'sedes' => $datos['sedes'] ?? []]);

        return redirect()->route('admin.usuarios')->with('ok', "Usuario {$usuario->email} creado como " . self::ROLES[$usuario->rol] . '.');
    }

    public function edit(int $id)
    {
        $usuario = $this->buscar($id);

        return view('admin.usuarios.form', [
            'usuario' => $usuario, 'roles' => self::ROLES,
            'sedes' => Sede::where('activa', true)->orderBy('nombre')->get(),
            'asignadas' => DB::table('sede_user')->where('user_id', $usuario->id)->pluck('sede_id')->map(fn ($x) => (int) $x)->all(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $usuario = $this->buscar($id);
        $datos = $this->validar($request, $usuario);

        if ($usuario->id === $request->user()->id && $datos['rol'] !== 'dueno') {
            return back()->withErrors(['rol' => 'No puedes quitarte a ti misma/o el rol de dueña/o.']);
        }

        $antes = ['name' => $usuario->name, 'email' => $usuario->email, 'rol' => $usuario->rol];
        DB::transaction(function () use ($usuario, $datos) {
            $usuario->forceFill(['name' => $datos['name'], 'email' => $datos['email'], 'rol' => $datos['rol']]);
            if (! empty($datos['password'])) {
                $usuario->password = $datos['password'];
            }
            $usuario->save();
            $this->asignarSedes($usuario, $datos['sedes'] ?? []);
        });

        Auditoria::registrar('usuario.editado', 'usuario', $usuario->id, [
            'antes' => $antes, 'despues' => ['name' => $usuario->name, 'email' => $usuario->email, 'rol' => $usuario->rol],
            'sedes' => $datos['sedes'] ?? [], 'clave_cambiada' => ! empty($datos['password']),
        ]);

        return redirect()->route('admin.usuarios')->with('ok', "Usuario {$usuario->email} actualizado.");
    }

    public function estado(Request $request, int $id)
    {
        $usuario = $this->buscar($id);
        if ($usuario->id === $request->user()->id) {
            return back()->withErrors(['usuario' => 'No puedes desactivar tu propia cuenta.']);
        }

        if ($usuario->activo) {
            $usuario->forceFill(['activo' => false])->save();
            DB::table('pos_tokens')->where('user_id', $usuario->id)->delete(); // cierra sus sesiones del POS
            Auditoria::registrar('usuario.desactivado', 'usuario', $usuario->id, ['email' => $usuario->email]);

            return back()->with('ok', "{$usuario->email} quedó desactivado: ya no puede entrar. Sus ventas se conservan.");
        }

        $tenant = Tenant::findOrFail($usuario->tenant_id);
        if (User::where('tenant_id', $tenant->id)->where('activo', true)->count() >= (int) $tenant->max_usuarios) {
            return back()->withErrors(['usuario' => "Tu plan permite {$tenant->max_usuarios} usuarios activos: desactiva otro antes."]);
        }
        $usuario->forceFill(['activo' => true])->save();
        Auditoria::registrar('usuario.reactivado', 'usuario', $usuario->id, ['email' => $usuario->email]);

        return back()->with('ok', "{$usuario->email} está activo de nuevo.");
    }

    /** User no usa el filtro global de negocio: se filtra a mano (otro negocio = 404). */
    private function buscar(int $id): User
    {
        return User::where('tenant_id', request()->user()->tenant_id)->findOrFail($id);
    }

    private function asignarSedes(User $u, array $sedeIds): void
    {
        DB::table('sede_user')->where('user_id', $u->id)->delete();
        if ($u->rol !== 'cajera') {
            return; // dueña/o y encargado/a trabajan en todas las sedes
        }
        $validas = Sede::whereIn('id', $sedeIds)->pluck('id'); // solo sedes del propio negocio
        $ahora = now();
        foreach ($validas as $sedeId) {
            DB::table('sede_user')->insert([
                'tenant_id' => $u->tenant_id, 'sede_id' => $sedeId, 'user_id' => $u->id,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
    }

    private function validar(Request $request, ?User $usuario): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $datos = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($usuario?->id)],
            'rol' => 'required|in:' . implode(',', array_keys(self::ROLES)),
            'password' => [$usuario ? 'nullable' : 'required', 'string', Password::min(8)->letters()->numbers()],
            'sedes' => 'nullable|array',
            'sedes.*' => 'integer',
        ], [
            'email.unique' => 'Ese correo ya está registrado.',
            'password.min' => 'La clave debe tener al menos 8 caracteres.',
        ]);

        if ($datos['rol'] === 'cajera' && empty($datos['sedes'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sedes' => 'Asigna al menos una sede a la cajera.']);
        }

        return $datos;
    }
}
