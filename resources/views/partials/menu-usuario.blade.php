<div class="usuario-actual">
    <div class="d-flex align-items-center gap-2">
        <span class="avatar" aria-hidden="true">{{ $iniciales }}</span>
        <div class="text-truncate">
            <div class="usuario-nombre text-truncate">{{ $usuario->nombre }}</div>
            <span class="etiqueta-rol">{{ $usuario->rol->nombre }}</span>
        </div>
    </div>
    <div class="usuario-acciones">
        <a href="{{ route('perfil.edit') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person"></i> Perfil</a>
        <form method="POST" action="{{ route('perfil.tema') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="tema" value="{{ $temaSiguiente }}">
            <button type="submit" class="btn btn-sm btn-outline-secondary boton-tema" aria-label="{{ $temaNombre }}" title="{{ $temaNombre }}"><i class="bi {{ $temaIcono }}"></i></button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-right"></i> Salir</button>
        </form>
    </div>
</div>
