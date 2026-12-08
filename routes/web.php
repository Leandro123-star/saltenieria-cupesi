<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\MetodoPagoController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SincronizacionVentaController;
use App\Http\Controllers\SucursalController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VentaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/sucursal-activa', [AuthController::class, 'chooseBranch'])->name('branch.choose');
    Route::post('/sucursal-activa', [AuthController::class, 'setBranch'])->name('branch.set');
    Route::get('/sesion/token', [SincronizacionVentaController::class, 'token'])->name('sesion.token');

    Route::middleware('sucursal.context')->group(function (): void {
    Route::resource('personas', PersonaController::class);
    Route::resource('usuarios', UsuarioController::class);
    Route::post('usuarios/{usuario}/reset-password', [UsuarioController::class, 'resetPassword'])->name('usuarios.reset-password');
    Route::resource('roles', RolController::class)->parameters(['roles' => 'rol']);
    Route::post('roles/{rol}/permisos', [RolController::class, 'syncPermisos'])->name('roles.permisos');
    Route::resource('permisos', PermisoController::class)->only(['index', 'create', 'store', 'edit', 'update'])->parameters(['permisos' => 'permiso']);
    Route::resource('sucursales', SucursalController::class)->parameters(['sucursales' => 'sucursal']);
    Route::resource('categorias', CategoriaController::class);
    Route::patch('categorias/{categoria}/reactivar', [CategoriaController::class, 'restore'])->name('categorias.restore');
    Route::resource('productos', ProductoController::class)->except(['show']);
    Route::get('productos/{producto}/show', [ProductoController::class, 'show'])->name('productos.show');
    Route::patch('productos/{producto}/stock', [ProductoController::class, 'updateStock'])->name('productos.stock');
    Route::patch('metodos-pago/{metodoPago}/reactivar', [MetodoPagoController::class, 'restore'])->name('metodos-pago.restore');
    Route::resource('metodos-pago', MetodoPagoController::class)->parameters(['metodos-pago' => 'metodoPago']);

    Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
    Route::get('inventario/producto/{producto}', [InventarioController::class, 'showProducto'])->name('inventario.producto');
    Route::get('inventario/stock-bajo', [InventarioController::class, 'stockBajo'])->name('inventario.stock-bajo');
    Route::patch('inventario/producto/{producto}/stock-minimo', [InventarioController::class, 'updateStockMinimo'])->name('inventario.stock-minimo');

    Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::get('ventas/create', [VentaController::class, 'create'])->name('ventas.create');
    Route::post('ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::post('ventas/sincronizar', [SincronizacionVentaController::class, 'store'])->name('ventas.sincronizar');
    Route::get('ventas/{venta}/corregir', [VentaController::class, 'corregir'])->name('ventas.corregir');
    Route::put('ventas/{venta}/corregir', [VentaController::class, 'actualizarCorreccion'])->name('ventas.corregir.update');
    Route::get('ventas/{venta}',[VentaController::class, 'show'])->name('ventas.show');
    Route::get('ventas/{venta}/comprobante', [VentaController::class, 'receipt'])->name('ventas.receipt');

    Route::get('cajas', [CajaController::class, 'index'])->name('cajas.index');
    Route::post('cajas/abrir', [CajaController::class, 'abrir'])->name('cajas.abrir');
    Route::get('cajas/estado/actual', [CajaController::class, 'estado'])->name('cajas.estado');
    Route::post('cajas/{caja}/cerrar', [CajaController::class, 'cerrar'])->name('cajas.cerrar');
    Route::get('cajas/{caja}', [CajaController::class, 'show'])->name('cajas.show');

     Route::get('reportes/ventas-periodo', [ReporteController::class, 'ventasPorPeriodo'])->name('reportes.ventas-periodo');
     Route::get('reportes/ventas-periodo/pdf', [ReporteController::class, 'ventasPorPeriodoPdf'])->name('reportes.ventas-periodo.pdf');
     Route::get('reportes/ventas-sucursal', [ReporteController::class, 'ventasPorSucursal'])->name('reportes.ventas-sucursal');
     Route::get('reportes/ventas-sucursal/pdf', [ReporteController::class, 'ventasPorSucursalPdf'])->name('reportes.ventas-sucursal.pdf');
     Route::get('reportes/productos-mas-vendidos', [ReporteController::class, 'productosMasVendidos'])->name('reportes.productos-mas-vendidos');
     Route::get('reportes/productos-mas-vendidos/pdf', [ReporteController::class, 'productosMasVendidosPdf'])->name('reportes.productos-mas-vendidos.pdf');
     Route::get('reportes/pagos', [ReporteController::class, 'pagos'])->name('reportes.pagos');
     Route::get('reportes/pagos/pdf', [ReporteController::class, 'pagosPdf'])->name('reportes.pagos.pdf');
     Route::get('reportes/cajas', [ReporteController::class, 'cajas'])->name('reportes.cajas');
     Route::get('reportes/cajas/pdf', [ReporteController::class, 'cajasPdf'])->name('reportes.cajas.pdf');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    });
});
