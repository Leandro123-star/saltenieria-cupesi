<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesSistema;
use App\Models\Venta;
use App\Services\VentaService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Recibe las ventas que el navegador de la sucursal guardó sin conexión
 * (IndexedDB) y las registra en la base central. Es idempotente: cada venta
 * trae un UUID generado en el navegador y una venta ya recibida no se repite.
 *
 * Resultado por venta:
 *  - SINCRONIZADA: registrada (o ya lo estaba).
 *  - OBSERVADA: registrada con diferencias anotadas en ventas.observacion.
 *  - RECHAZADA: no se registró; el navegador la conserva con el mensaje.
 */
class SincronizacionVentaController extends Controller
{
    use AuthorizesSistema;

    public function __construct(private readonly VentaService $ventaService) {}

    /** Token CSRF vigente para que el sincronizador no use el de una página guardada. */
    public function token(Request $request): JsonResponse
    {
        return response()->json([
            'token' => csrf_token(),
            'id_usuario' => $request->user()->getKey(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission('registrar_ventas');
        $data = $request->validate([
            'ventas' => ['required', 'array', 'min:1', 'max:200'],
            'ventas.*.uuid' => ['required', 'uuid'],
        ]);

        $resultados = [];
        foreach ($request->input('ventas') as $indice => $venta) {
            $uuid = $data['ventas'][$indice]['uuid'];
            $resultados[] = ['uuid' => $uuid] + $this->procesar(is_array($venta) ? $venta : [], $uuid);
        }

        return response()->json(['resultados' => $resultados]);
    }

    private function procesar(array $venta, string $uuid): array
    {
        $existente = Venta::where('uuid_cliente', $uuid)->first();
        if ($existente) {
            return (int) $existente->id_usuario === (int) auth()->id()
                ? ['estado' => 'SINCRONIZADA', 'id_venta' => $existente->getKey()]
                : ['estado' => 'RECHAZADA', 'mensaje' => 'El identificador de la venta ya fue usado por otro usuario.'];
        }

        $validador = validator($venta, [
            'id_sucursal' => ['required', 'integer', 'exists:sucursales,id_sucursal'],
            'fecha_venta_local' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_producto' => ['required', 'integer', 'distinct'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000'],
            'detalles.*.precio_unitario' => ['required', 'numeric', 'gt:0', 'max:99999.99'],
            'pagos' => ['required', 'array', 'min:1'],
            'pagos.*.id_metodo_pago' => ['required', 'integer'],
            'pagos.*.importe' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
        ], [
            'fecha_venta_local.before_or_equal' => 'La fecha de la venta está en el futuro; revise la hora de la computadora.',
            'detalles.*.id_producto.distinct' => 'Un mismo producto no puede repetirse en la venta.',
        ]);
        if ($validador->fails()) {
            return ['estado' => 'RECHAZADA', 'mensaje' => $validador->errors()->first()];
        }
        $datos = $validador->validated() + ['uuid' => $uuid];

        if (! $this->canUseSucursal((int) $datos['id_sucursal'])) {
            return ['estado' => 'RECHAZADA', 'mensaje' => 'No tiene acceso a esta sucursal.'];
        }

        try {
            $resultado = $this->ventaService->registrarSincronizada($datos, (int) auth()->id());
        } catch (ValidationException $e) {
            return ['estado' => 'RECHAZADA', 'mensaje' => collect($e->errors())->flatten()->first()];
        } catch (UniqueConstraintViolationException) {
            // Otra petición registró el mismo UUID al mismo tiempo.
            return ['estado' => 'SINCRONIZADA', 'id_venta' => Venta::where('uuid_cliente', $uuid)->value('id_venta')];
        }

        return $resultado['observaciones']
            ? ['estado' => 'OBSERVADA', 'id_venta' => $resultado['venta']->getKey(), 'mensaje' => implode(' ', $resultado['observaciones'])]
            : ['estado' => 'SINCRONIZADA', 'id_venta' => $resultado['venta']->getKey()];
    }
}
