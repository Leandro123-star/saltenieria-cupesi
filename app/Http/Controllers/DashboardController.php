<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Categoria;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Sucursal;

class DashboardController extends Controller
{
    use AuthorizesSistema;

    public function index(Request $request)
    {
        $this->authorizePermission('visualizar_panel');
        $fecha = $request->date('fecha') ?? now();
        $query = DB::table('ventas as v')->whereDate('v.fecha_venta', $fecha);
        if ($this->limitarASucursalesAutorizadas()) {
            $query->whereIn('v.id_sucursal', $this->activeSucursalIds());
        }
        $summary = (clone $query)->selectRaw('COUNT(*) cantidad_ventas, COALESCE(SUM(total), 0) ingresos')->first();
        $byBranch = (clone $query)->join('sucursales as s', 's.id_sucursal', '=', 'v.id_sucursal')->select('s.nombre')->selectRaw('COUNT(*) cantidad, COALESCE(SUM(v.total), 0) total')->groupBy('s.id_sucursal', 's.nombre')->get();
        if ($request->expectsJson()) return response()->json(['resumen' => $summary, 'ventas_por_sucursal' => $byBranch]);

        return view('dashboard', compact('summary', 'byBranch'));
    }
}
