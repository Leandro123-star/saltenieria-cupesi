@extends('layouts.app')
@section('title', 'Permisos')
@section('content')
<div class="heading">
    <h2>Catálogo de permisos</h2>
    <a class="btn" href="{{ route('permisos.create') }}">+ Nuevo permiso</a>
</div>

<div class="card scroll">
    <table>
        <thead>
            <tr>
                <th>Permiso</th>
                <th>Descripción</th>
                <th>Roles asignados</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            @forelse($permisos as $permiso)
                <tr>
                    <td><strong>{{ $permiso->nombre }}</strong></td>
                    <td>{{ $permiso->descripcion ?: '—' }}</td>
                    <td>{{ $permiso->roles_count }}</td>
                    <td>
                        <a class="btn small" href="{{ route('permisos.edit', $permiso) }}">Editar</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No hay permisos.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    {{ $permisos->links() }}
</div>
@endsection
