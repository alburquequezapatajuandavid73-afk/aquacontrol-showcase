<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth; // 🚀 IMPORTAMOS LA FACHADA DE AUTENTICACIÓN
use Symfony\Component\HttpFoundation\Response;

class CheckEstado
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Usamos Auth:: de forma estricta para que el editor y Laravel lo entiendan perfectamente
        if (Auth::check() && Auth::user()->estado == 0) {
            
            Auth::logout(); // Cerramos sesión de forma segura

            // Invalidamos la sesión actual y regeneramos el token CSRF por seguridad
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Redireccionamos al login con el mensaje de error
            return redirect()->route('login')->with('error', 'Tu cuenta ha sido desactivada. Contacta al administrador.');
        }

        return $next($request);
    }
}