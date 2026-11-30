@extends('layouts.app')
@section('title', 'Editar permiso')
@section('content')
<div class="heading">
    <h2>Editar permiso</h2>
    <a class="btn out" href="{{ route('permisos.index') }}">Volver</a>
</div>

<div class="card">
    <form method="POST" action="{{ route('permisos.update', $permiso) }}">
        @csrf
        @method('PUT')
        <div class="formgrid">
            <div class="f">
                <label for="permiso-nombre-actual">Nombre técnico actual</label>
                <input id="permiso-nombre-actual" type="text" value="{{ $permiso->nombre }}" readonly>
            </div>
            <div class="f">
                <label for="permiso-nombre">Nuevo nombre técnico *</label>
                <input id="permiso-nombre" name="nombre" maxlength="30"
                       pattern="[a-z][a-z0-9_]*( [a-z0-9_]+)*"
                       title="Solo minúsculas, números, guiones bajos y espacios simples entre palabras"
                       value="{{ old('nombre', $permiso->nombre) }}" required autofocus>
            </div>
            <div class="f">
                <label for="permiso-descripcion">Descripción</label>
                <input id="permiso-descripcion" name="descripcion" maxlength="100"
                       value="{{ old('descripcion', $permiso->descripcion) }}">
            </div>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Guardar cambios</button>
            <a class="btn out" href="{{ route('permisos.index') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
