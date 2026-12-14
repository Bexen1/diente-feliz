<details @class(['panel alerta-inicio', 'alerta-inicio-urgente' => $urgente, 'alerta-inicio-vacia' => $total === 0]) name="alertas-inicio">
    <summary class="alerta-inicio-resumen">
        <i class="bi {{ $icono }} {{ $color }}" aria-hidden="true"></i>
        <strong>{{ $titulo }} ({{ $total }})</strong>
        <i class="bi bi-chevron-down alerta-inicio-flecha" aria-hidden="true"></i>
    </summary>
    <div class="alerta-inicio-lista" @if ($total > 0) tabindex="0" role="region" aria-label="{{ $titulo }}" @endif>
        {{ $slot }}
    </div>
</details>
