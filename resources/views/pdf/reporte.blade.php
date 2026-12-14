@extends('pdf.layout')

@section('titulo', $reporte['titulo'])
@section('documento', $reporte['titulo'])
@section('referencia', $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'))

@section('contenido')
    <style>
        .reporte-resumen { margin: 0 0 8px; }
        .reporte-resumen div { display: inline-block; margin: 0 10px 5px 0; padding: 3px 6px; background: #e6f2f0; }
        .reporte-resumen dd { margin: 0; font-weight: bold; }
    </style>
    @include('reportes.resumen')
    <table class="tabla">
        <thead>
        <tr>
            @foreach ($reporte['columnas'] as $columna)
                <th>{{ $columna }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @forelse ($reporte['filas'] as $fila)
            <tr>
                @foreach ($fila as $i => $valor)
                    @if (in_array($i, $reporte['moneda'] ?? [], true) || (is_float($valor) && preg_match('/Monto|Pagado/', $reporte['columnas'][$i])))
                        <td class="numero">@pesos($valor)</td>
                    @elseif (is_int($valor) || is_float($valor))
                        <td class="numero">{{ $valor }}</td>
                    @else
                        <td>{{ $valor }}</td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($reporte['columnas']) }}" class="vacio">Sin datos para el período.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
