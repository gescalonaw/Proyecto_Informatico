<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rutas que solo la dueña/o puede usar: sedes, usuarios, configuración y auditoría (RNF-S-2). */
class SoloDuena
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->rol !== 'dueno') {
            abort(403, 'Solo la dueña o el dueño del negocio puede hacer esto.');
        }

        return $next($request);
    }
}
