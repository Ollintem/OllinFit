<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\CashRegister;

class CheckCashRegisterOpen
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Se verifica si existe al menos una caja con estado 'abierta'
        // (Nota: para un esquema de cajas por usuario puede añadirse ->where('user_id', auth()->id()) )
        $cajaAbierta = CashRegister::where('status', 'abierta')->first();

        // Si no hay caja abierta, se bloquea el acceso y se redirige
        if (!$cajaAbierta) {
            return redirect()->route('caja.index')->with('error', 'Caja cerrada. Debes abrir un nuevo turno antes de registrar cobros o ventas.');
        }

        // Si la caja está abierta, se permite continuar
        return $next($request);
    }
}