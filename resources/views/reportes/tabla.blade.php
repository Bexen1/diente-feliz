@php
    $mostrarSeguimiento = ($pacientesSeguimiento ?? collect())->isNotEmpty() && ($enlacesActivos ?? false);
    $mostrados = [];
@endphp
<table class="table table-sm align-middle mb-0">
    <thead>
    <tr>
        @foreach ($reporte['columnas'] as $columna)
            <th>{{ $columna }}</th>
        @endforeach
        @if ($mostrarSeguimiento) <th>Seguimiento</th> @endif
    </tr>
    </thead>
    <tbody>
    @forelse (($filas ?? $reporte['filas']) as $indice => $fila)
        <tr>
            @foreach ($fila as $i => $valor)
                @if (($enlacesActivos ?? false) && isset($reporte['enlaces'][$indice][$i]))
                    <td class="mono text-end"><a href="{{ $reporte['enlaces'][$indice][$i] }}" aria-label="Ver presupuesto {{ $valor }}">{{ $valor }}</a></td>
                @elseif (in_array($i, $reporte['moneda'] ?? [], true) || (is_float($valor) && preg_match('/Monto|Pagado/', $reporte['columnas'][$i])))
                    <td class="mono text-end">@pesos($valor)</td>
                @elseif (is_int($valor) || is_float($valor))
                    <td class="mono text-end">{{ $valor }}</td>
                @else
                    <td>{{ $valor }}</td>
                @endif
            @endforeach
            @if ($mostrarSeguimiento)
                @php($paciente = $pacientesSeguimiento->get($reporte['pacientes_seguimiento'][$indice] ?? 0))
                <td>
                    @if ($paciente && ! isset($mostrados[$paciente->id]))
                        @php($mostrados[$paciente->id] = true)
                        @include('reportes.acciones-seguimiento', ['paciente' => $paciente])
                    @endif
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ count($reporte['columnas']) + (int) $mostrarSeguimiento }}" class="text-body-secondary">Sin datos para el período.</td></tr>
    @endforelse
    </tbody>
</table>
