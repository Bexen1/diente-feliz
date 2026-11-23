@extends('pdf.layout')

@section('titulo', $titulo.' · '.$paciente->nombre)
@section('documento', $titulo)
@section('referencia', $paciente->rut)

@section('contenido')
    <p><strong>Paciente</strong> {{ $paciente->nombre }}</p>

    @if ($pieza !== null)
        <p><strong>Pieza</strong> {{ $pieza }}</p>
    @endif

    @if ($seccion === 'odontograma')
        @foreach (\App\Services\OdontogramaService::FILAS as $denticion => [$derecha, $izquierda])
            <h2>{{ $denticion }}</h2>
            <table class="tabla" style="table-layout: fixed;">
                <tbody><tr>
                    @foreach (array_merge($derecha, $izquierda) as $numero)
                        @php($estado = $odontograma[$numero]['estado'] ?? 'sano')
                        <td style="text-align: center; {{ $estado !== 'sano' ? 'background: #e6f2f0;' : '' }}">
                            <strong>{{ $numero }}</strong><br>
                            {{ \App\Services\OdontogramaService::ESTADOS[$estado][0] ?: '·' }}
                        </td>
                    @endforeach
                </tr></tbody>
            </table>
        @endforeach
        <p class="tenue">
            @foreach (\App\Services\OdontogramaService::ESTADOS as [$letra, $nombre])
                <strong>{{ $letra ?: '·' }}</strong> {{ $nombre }}@unless($loop->last) · @endunless
            @endforeach
        </p>
        <h2>Hallazgos registrados</h2>
    @endif

    @if ($seccion === 'radiografias')
        @php($disco = \Illuminate\Support\Facades\Storage::disk('local'))
        @forelse ($radiografias as $radiografia)
            <div style="page-break-inside: avoid; padding-bottom: 10px;">
                <h2>Radiografía del {{ $radiografia->fecha->format('d/m/Y') }}</h2>
                @if ($disco->exists($radiografia->ruta_archivo))
                    <img src="{{ $disco->path($radiografia->ruta_archivo) }}" style="max-width: 100%; max-height: 340px;" alt="Radiografía">
                @else
                    <p class="vacio">Archivo de imagen no disponible.</p>
                @endif
                <p style="white-space: pre-line;">{{ $radiografia->diagnostico ?: 'Sin diagnóstico registrado' }}</p>
            </div>
        @empty
            <p class="vacio">Sin radiografías registradas.</p>
        @endforelse
    @elseif ($seccion === 'observaciones')
        <p style="white-space: pre-line;">{{ $observaciones ?: 'Sin observaciones registradas.' }}</p>
    @elseif (count($filas) > 0)
        <table class="tabla">
            @if ($columnas !== [])
                <thead><tr>
                    @foreach ($columnas as $columna)<th>{{ $columna }}</th>@endforeach
                </tr></thead>
            @endif
            <tbody>
                @foreach ($filas as $fila)
                    <tr>@foreach ($fila as $valor)<td style="white-space: pre-line;">{{ $valor }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="vacio">Sin registros en esta sección.</p>
    @endif
@endsection
