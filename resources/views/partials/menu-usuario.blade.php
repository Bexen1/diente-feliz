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
            @if ($tema !== 'oscuro')
                <button type="submit" name="tema" value="oscuro" @class(['btn btn-sm btn-outline-secondary boton-tema', 'boton-tema-en-claro' => $tema === 'auto'])
                        aria-label="Cambiar a tema oscuro" title="Cambiar a tema oscuro"><i class="bi bi-moon-stars" aria-hidden="true"></i></button>
            @endif
            @if ($tema !== 'claro')
                <button type="submit" name="tema" value="claro" @class(['btn btn-sm btn-outline-secondary boton-tema', 'boton-tema-en-oscuro' => $tema === 'auto'])
                        aria-label="Cambiar a tema claro" title="Cambiar a tema claro"><i class="bi bi-sun" aria-hidden="true"></i></button>
            @endif
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-right"></i> Salir</button>
        </form>
    </div>
</div>
