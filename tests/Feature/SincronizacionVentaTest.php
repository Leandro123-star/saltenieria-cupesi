<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SincronizacionVentaTest extends TestCase
{
    private Sucursal $sucursal;

    private Usuario $cajero;

    private Producto $producto;

    private MetodoPago $efectivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sucursal = $this->createSucursal();
        $this->cajero = $this->createUsuario(['registrar_ventas'], [$this->sucursal]);
        $this->producto = $this->createProducto($this->createCategoria(), ['precio' => '10.00']);
        $this->sucursal->productos()->attach($this->producto, ['stock_actual' => 5, 'stock_minimo' => 1]);
        $this->efectivo = $this->createMetodoPago('Efectivo');
    }

    private function abrirCaja(?Carbon $apertura = null): Caja
    {
        return Caja::create([
            'fecha_apertura' => $apertura ?? now()->subHours(2), 'monto_inicial' => '0.00', 'estado' => 'ABIERTA',
            'id_sucursal' => $this->sucursal->getKey(), 'id_usuario_apertura' => $this->cajero->getKey(),
        ]);
    }

    private function ventaOffline(array $cambios = []): array
    {
        return array_replace([
            'uuid' => (string) Str::uuid(),
            'id_sucursal' => $this->sucursal->getKey(),
            'fecha_venta_local' => now()->subHour()->utc()->toIso8601String(),
            'detalles' => [['id_producto' => $this->producto->getKey(), 'cantidad' => 2, 'precio_unitario' => '10.00']],
            'pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '20.00']],
        ], $cambios);
    }

    private function sincronizar(array $ventas)
    {
        return $this->actingAs($this->cajero)->postJson(route('ventas.sincronizar'), ['ventas' => $ventas]);
    }

    private function stock(): int
    {
        return (int) DB::table('producto_sucursal')
            ->where('id_producto', $this->producto->getKey())
            ->where('id_sucursal', $this->sucursal->getKey())
            ->value('stock_actual');
    }

    public function test_sincroniza_venta_offline_con_hora_local_y_descuenta_stock(): void
    {
        $caja = $this->abrirCaja();
        $venta = $this->ventaOffline();

        $this->sincronizar([$venta])->assertOk()
            ->assertJsonPath('resultados.0.uuid', $venta['uuid'])
            ->assertJsonPath('resultados.0.estado', 'SINCRONIZADA');

        $registrada = Venta::where('uuid_cliente', $venta['uuid'])->firstOrFail();
        $this->assertSame('OFFLINE', $registrada->origen);
        $this->assertSame('CONFIRMADA', $registrada->estado);
        $this->assertSame($caja->getKey(), $registrada->id_caja);
        $this->assertNull($registrada->observacion);
        $this->assertNotNull($registrada->sincronizado_el);
        $this->assertTrue($registrada->fecha_venta->equalTo(Carbon::parse($venta['fecha_venta_local'])));
        $this->assertSame(3, $this->stock());
    }

    public function test_enviar_el_mismo_lote_dos_veces_no_duplica(): void
    {
        $this->abrirCaja();
        $venta = $this->ventaOffline();

        $this->sincronizar([$venta])->assertOk();
        $this->sincronizar([$venta, $venta])->assertOk()
            ->assertJsonPath('resultados.0.estado', 'SINCRONIZADA')
            ->assertJsonPath('resultados.1.estado', 'SINCRONIZADA');

        $this->assertSame(1, Venta::where('uuid_cliente', $venta['uuid'])->count());
        $this->assertSame(3, $this->stock());
    }

    public function test_post_en_linea_con_mismo_uuid_no_duplica(): void
    {
        $this->abrirCaja();
        $payload = [
            'uuid_cliente' => (string) Str::uuid(),
            'id_sucursal' => $this->sucursal->getKey(),
            'detalles' => [['id_producto' => $this->producto->getKey(), 'cantidad' => 1]],
            'pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '10.00']],
        ];

        $this->actingAs($this->cajero)->postJson(route('ventas.store'), $payload)->assertCreated();
        $this->actingAs($this->cajero)->postJson(route('ventas.store'), $payload)->assertOk();

        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame('ONLINE', Venta::first()->origen);
        $this->assertSame(4, $this->stock());
    }

    public function test_stock_insuficiente_queda_observada_y_stock_en_cero(): void
    {
        $this->abrirCaja();
        $venta = $this->ventaOffline([
            'detalles' => [['id_producto' => $this->producto->getKey(), 'cantidad' => 7, 'precio_unitario' => '10.00']],
            'pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '70.00']],
        ]);

        $this->sincronizar([$venta])->assertOk()->assertJsonPath('resultados.0.estado', 'OBSERVADA');

        $registrada = Venta::where('uuid_cliente', $venta['uuid'])->firstOrFail();
        $this->assertSame('CONFIRMADA', $registrada->estado);
        $this->assertStringContainsString('faltaron 2 u.', $registrada->observacion);
        $this->assertSame(0, $this->stock());
    }

    public function test_respeta_el_precio_cobrado_en_la_sucursal(): void
    {
        $this->abrirCaja();
        $this->producto->update(['precio' => '12.00']);
        $venta = $this->ventaOffline();

        $this->sincronizar([$venta])->assertOk()->assertJsonPath('resultados.0.estado', 'OBSERVADA');

        $registrada = Venta::where('uuid_cliente', $venta['uuid'])->firstOrFail();
        $this->assertSame('20.00', (string) $registrada->total);
        $this->assertStringContainsString('cobrado Bs 10.00, actual Bs 12.00', $registrada->observacion);
    }

    public function test_caja_cerrada_despues_de_la_venta_se_asocia_y_queda_observada(): void
    {
        $caja = $this->abrirCaja(now()->subHours(3));
        $caja->update(['estado' => 'CERRADA', 'fecha_cierre' => now()->subMinutes(30)]);
        $venta = $this->ventaOffline();

        $this->sincronizar([$venta])->assertOk()->assertJsonPath('resultados.0.estado', 'OBSERVADA');

        $registrada = Venta::where('uuid_cliente', $venta['uuid'])->firstOrFail();
        $this->assertSame($caja->getKey(), $registrada->id_caja);
        $this->assertStringContainsString('no está incluida en su arqueo', $registrada->observacion);
    }

    public function test_sin_ninguna_caja_queda_rechazada(): void
    {
        $this->sincronizar([$this->ventaOffline()])->assertOk()
            ->assertJsonPath('resultados.0.estado', 'RECHAZADA');

        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame(5, $this->stock());
    }

    public function test_pagos_distintos_al_total_quedan_rechazados_sin_escribir_nada(): void
    {
        $this->abrirCaja();
        $venta = $this->ventaOffline(['pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '15.00']]]);

        $this->sincronizar([$venta])->assertOk()
            ->assertJsonPath('resultados.0.estado', 'RECHAZADA')
            ->assertJsonPath('resultados.0.mensaje', 'La suma de los pagos debe coincidir con el total.');

        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('detalle_venta', 0);
        $this->assertSame(5, $this->stock());
    }

    public function test_una_venta_rechazada_no_impide_las_demas_del_lote(): void
    {
        $this->abrirCaja();
        $mala = $this->ventaOffline(['pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '1.00']]]);
        $buena = $this->ventaOffline();

        $this->sincronizar([$mala, $buena])->assertOk()
            ->assertJsonPath('resultados.0.estado', 'RECHAZADA')
            ->assertJsonPath('resultados.1.estado', 'SINCRONIZADA');
        $this->assertDatabaseCount('ventas', 1);
    }

    public function test_sucursal_no_autorizada_queda_rechazada(): void
    {
        $otra = $this->createSucursal();
        $this->abrirCaja();

        $this->sincronizar([$this->ventaOffline(['id_sucursal' => $otra->getKey()])])->assertOk()
            ->assertJsonPath('resultados.0.estado', 'RECHAZADA')
            ->assertJsonPath('resultados.0.mensaje', 'No tiene acceso a esta sucursal.');
        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_sin_permiso_de_ventas_responde_403(): void
    {
        $otro = $this->createUsuario([], [$this->sucursal], 'Practicante');

        $this->actingAs($otro)->postJson(route('ventas.sincronizar'), ['ventas' => [$this->ventaOffline()]])
            ->assertForbidden();
    }

    public function test_token_de_sesion(): void
    {
        $this->actingAs($this->cajero)->getJson(route('sesion.token'))->assertOk()
            ->assertJsonStructure(['token', 'id_usuario'])
            ->assertJsonPath('id_usuario', $this->cajero->getKey());

        auth()->logout();
        $this->getJson(route('sesion.token'))->assertUnauthorized();
    }

    public function test_historial_filtra_por_origen(): void
    {
        $this->abrirCaja();
        $this->sincronizar([$this->ventaOffline()])->assertOk();
        $this->actingAs($this->cajero)->postJson(route('ventas.store'), [
            'id_sucursal' => $this->sucursal->getKey(),
            'detalles' => [['id_producto' => $this->producto->getKey(), 'cantidad' => 1]],
            'pagos' => [['id_metodo_pago' => $this->efectivo->getKey(), 'importe' => '10.00']],
        ])->assertCreated();

        $this->actingAs($this->cajero)->getJson(route('ventas.index', ['origen' => 'OFFLINE']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.origen', 'OFFLINE');
        $this->actingAs($this->cajero)->getJson(route('ventas.index', ['origen' => 'ONLINE']))
            ->assertOk()->assertJsonPath('total', 1);
    }
}
