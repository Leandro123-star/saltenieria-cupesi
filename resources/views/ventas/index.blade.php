@extends('layouts.app')
@section('title', 'Historial de ventas')
@section('content')
<div class="heading">
    <h2>Historial de ventas</h2>
    <a class="btn" href="{{ route('ventas.create') }}">+ Registrar venta</a>
</div>

<div class="card">
    <form method="GET" action="{{ route('ventas.index') }}" class="formgrid">
        <div class="f">
            <label for="desde">Fecha inicial</label>
            <input id="desde" type="date" name="desde" value="{{ request('desde') }}">
        </div>
        <div class="f">
            <label for="hasta">Fecha final</label>
            <input id="hasta" type="date" name="hasta" value="{{ request('hasta') }}">
        </div>
        <div class="f">
            <label for="origen">Origen</label>
            <select id="origen" name="origen">
                <option value="">Todas</option>
                <option value="ONLINE" @selected(request('origen') === 'ONLINE')>En línea</option>
                <option value="OFFLINE" @selected(request('origen') === 'OFFLINE')>Sin conexión</option>
                <option value="OBSERVADAS" @selected(request('origen') === 'OBSERVADAS')>Observadas</option>
            </select>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Filtrar</button>
            <a class="btn out" href="{{ route('ventas.index') }}">Limpiar</a>
        </div>
    </form>
</div>

<div class="card" id="pendientes" style="display:none">
    <h2 style="margin-top:0">Ventas pendientes de sincronizar</h2>
    <p class="muted" style="margin-top:0">Se hicieron sin internet y están guardadas solo en esta computadora. Se suben solas cuando hay conexión.</p>
    <div class="scroll">
        <table>
            <thead>
                <tr><th>Código</th><th>Hora de la venta</th><th>Cajero</th><th>Productos</th><th>Total</th><th>Estado</th><th>Acción</th></tr>
            </thead>
            <tbody id="pendientes-filas"></tbody>
        </table>
    </div>
</div>

<div class="card scroll">
    <table>
        <thead>
            <tr>
                <th>Número de venta</th>
                <th>Fecha y hora</th>
                <th>Sucursal</th>
                <th>Cajero</th>
                <th>Total</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            @forelse($ventas as $venta)
                <tr>
                    <td>
                        #{{ $venta->id_venta }}
                        @if($venta->origen === 'OFFLINE')<span class="pill off" title="Registrada sin conexión; sincronizada el {{ $venta->sincronizado_el?->format('d/m/Y H:i') }}">Offline</span>@endif
                        @if($venta->observacion)<span title="{{ $venta->observacion }}" aria-label="Venta observada">⚠</span>@endif
                    </td>
                    <td>{{ $venta->fecha_venta?->format('d/m/Y H:i') }}</td>
                    <td>{{ $venta->sucursal?->nombre ?: '—' }}</td>
                    <td>{{ $venta->usuario?->nombre_usuario ?: '—' }}</td>
                    <td>Bs {{ number_format((float) $venta->total, 2, ',', '.') }}</td>
                    <td>
                        <a class="btn out small" href="{{ route('ventas.show', $venta) }}">Ver detalle de venta</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted">No hay ventas registradas para el período seleccionado.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    {{ $ventas->links() }}
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const tarjeta = document.getElementById('pendientes');
    const filas = document.getElementById('pendientes-filas');
    if (!window.CupesiOffline) return;

    const celda = (texto) => { const td = document.createElement('td'); td.textContent = texto; return td; };
    const boton = (texto, accion) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn out small'; b.textContent = texto; b.addEventListener('click', accion); return b; };

    async function pintar() {
        const ventas = await window.CupesiOffline.listar();
        tarjeta.style.display = ventas.length ? '' : 'none';
        filas.innerHTML = '';
        for (const v of ventas) {
            const tr = document.createElement('tr');
            const propia = Number(v.id_usuario) === Number(window.CUPESI.idUsuario);
            tr.append(
                celda(v.uuid.slice(0, 8).toUpperCase()),
                celda(new Date(v.fecha_venta_local).toLocaleString('es-BO')),
                celda(v.nombre_usuario || '—'),
                celda(v.detalles.map(d => `${d.cantidad} × ${d.nombre}`).join(', ')),
                celda('Bs ' + v.total),
            );
            const estado = celda(v.estado === 'RECHAZADA' ? 'Con error: ' + (v.mensaje || '') : (propia ? 'Pendiente' : 'Pendiente (debe iniciar sesión ' + (v.nombre_usuario || 'su cajero') + ')'));
            if (v.estado === 'RECHAZADA') estado.style.color = '#a61b1b';
            tr.append(estado);
            const acciones = document.createElement('td');
            if (propia && v.estado === 'RECHAZADA') {
                acciones.append(boton('Reintentar', () => window.CupesiOffline.reintentar(v.uuid)), ' ');
                acciones.append(boton('Descartar', () => {
                    if (confirm('¿Descartar esta venta? No se registrará en el sistema y no se podrá recuperar.')) window.CupesiOffline.descartar(v.uuid);
                }));
            } else if (propia) {
                acciones.append(boton('Sincronizar ahora', () => window.CupesiOffline.sincronizar()));
            }
            tr.append(acciones);
            filas.append(tr);
        }
    }

    document.addEventListener('cupesi:cola', pintar);
    pintar();
});
</script>
@endsection
