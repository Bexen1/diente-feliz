<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteRequest;
use App\Models\Box;
use App\Models\Doctor;
use App\Models\Sucursal;
use App\Models\VistaReporte;
use App\Services\AuditoriaService;
use App\Services\PdfService;
use App\Services\ReporteExcelService;
use App\Services\ReporteService;
use App\Services\SeguimientoPacienteService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function index(ReporteRequest $request, ReporteService $reportes, SeguimientoPacienteService $seguimiento)
    {
        $tipo = $request->validated('tipo') ?? 'doctores';
        $usuario = $request->user();
        abort_if($tipo === 'tratamientos' && ! $usuario->puede('fichas.gestionar'), 403);
        $formato = $request->validated('formato') ?? 'pantalla';

        $desdeSolicitado = $request->validated('desde');
        $hastaSolicitado = $request->validated('hasta');
        $hasta = $hastaSolicitado ? Carbon::parse($hastaSolicitado) : match (true) {
            $desdeSolicitado !== null => Carbon::parse($desdeSolicitado)->endOfMonth(),
            in_array($tipo, ['saldos', 'tratamientos'], true) => today(),
            default => today()->endOfMonth(),
        };
        $emisionMasAntigua = $desdeSolicitado ? null : $reportes->primeraEmision($tipo, $hasta, $usuario);
        $desde = Carbon::parse($desdeSolicitado ?? $emisionMasAntigua ?? $hasta->copy()->startOfMonth())->startOfDay();
        $filtros = $request->filtros($tipo);
        $reporte = $reportes->generar($tipo, $desde, $hasta, $usuario, $filtros);

        if ($formato !== 'pantalla') {
            AuditoriaService::registrar('exportar_reporte', 'reportes', null, null, [
                'tipo' => $tipo, 'formato' => $formato, 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
            ] + $filtros);
        }

        $archivo = "reporte-{$tipo}-{$desde->format('Ymd')}-{$hasta->format('Ymd')}";
        $datos = compact('reporte', 'tipo', 'desde', 'hasta', 'filtros');

        if ($formato === 'csv') {
            return $this->csv($reporte, $archivo.'.csv', $desde, $hasta);
        }

        if ($formato === 'xlsx') {
            return response(app(ReporteExcelService::class)->generar($reporte, $desde, $hasta), 200, [
                'Content-Type' => ReporteExcelService::MIME,
                'Content-Disposition' => 'attachment; filename="'.$archivo.'.xlsx"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        if ($formato === 'pdf') {
            return app(PdfService::class)->descargar('pdf.reporte', $datos,
                $archivo.'.pdf', count($reporte['columnas']) > 6 ? 'landscape' : 'portrait')
                ->header('Cache-Control', 'private, no-store');
        }

        if ($formato === 'imprimir') {
            return response()->view('reportes.imprimir', $datos)->header('Cache-Control', 'private, no-store');
        }

        $tipos = ReporteService::TIPOS;
        if (! $usuario->puede('fichas.gestionar')) {
            unset($tipos['tratamientos']);
        }
        $sucursales = Sucursal::orderBy('nombre')->get(['id', 'nombre']);
        $doctores = Doctor::with('usuario')
            ->when(! $usuario->veTodaLaAgenda(), fn ($q) => $q->where('usuario_id', $usuario->id))
            ->get()->sortBy('nombre');
        $boxes = Box::with('sucursal')->orderBy('sucursal_id')->orderBy('nombre')->get();

        $parametros = ['tipo' => $tipo, 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()] + $filtros;
        $porPagina = 25;
        $total = count($reporte['filas']);
        $pagina = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($total / $porPagina)));
        $filas = array_slice($reporte['filas'], ($pagina - 1) * $porPagina, $porPagina, true);
        $filasPagina = (new LengthAwarePaginator($filas, $total, $porPagina, $pagina, ['path' => route('reportes.index')]))
            ->appends($parametros)->fragment('resultado-reporte');
        $pacientesSeguimiento = collect();
        $ids = array_intersect_key($reporte['pacientes_seguimiento'] ?? [], $filas);
        if ($ids && $usuario->veTodaLaAgenda()) {
            $pacientesSeguimiento = $seguimiento->pendientes($usuario)->whereKey(array_unique($ids))->get()->keyBy('id');
        }
        $vistas = VistaReporte::where('usuario_id', $usuario->id)->orderBy('nombre')->get()
            ->filter(fn (VistaReporte $vista) => isset($tipos[$vista->parametros['tipo']]));
        $accesos = [
            'Caja de hoy' => ['tipo' => 'caja'] + VistaReporte::fechas('hoy'),
            'Inasistencias de la semana' => ['tipo' => 'citas', 'estado_cita' => 'no_asistio'] + VistaReporte::fechas('semana'),
            'Saldos de más de 30 días' => ['tipo' => 'saldos', 'antiguedad' => 'mas-de-30'],
        ];

        return response()->view('reportes.index', $datos + compact(
            'tipos', 'sucursales', 'doctores', 'boxes', 'parametros', 'filasPagina', 'pacientesSeguimiento', 'vistas', 'accesos'
        ))
            ->header('Cache-Control', 'private, no-store');
    }

    private function csv(array $reporte, string $nombreArchivo, Carbon $desde, Carbon $hasta): StreamedResponse
    {
        return response()->streamDownload(function () use ($reporte, $desde, $hasta) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $reporte['columnas'], ';', escape: '');
            foreach ($reporte['filas'] as $fila) {
                fputcsv($salida, array_map(fn ($valor) => $this->celdaSegura($valor), $fila), ';', escape: '');
            }
            if (isset($reporte['resumen']) || isset($reporte['nota']) || ! empty($reporte['criterios'])) {
                fputcsv($salida, [], ';', escape: '');
                fputcsv($salida, ['Período', $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y')], ';', escape: '');
            }
            if (! empty($reporte['resumen'])) {
                fputcsv($salida, ['Resumen', 'Valor'], ';', escape: '');
                foreach ($reporte['resumen'] as $etiqueta => $valor) {
                    fputcsv($salida, [$etiqueta, $valor], ';', escape: '');
                }
            }
            foreach ($reporte['criterios'] ?? [] as $etiqueta => $valor) {
                fputcsv($salida, [$etiqueta, $this->celdaSegura($valor)], ';', escape: '');
            }
            if (isset($reporte['nota'])) {
                fputcsv($salida, [$reporte['nota']], ';', escape: '');
            }
            fclose($salida);
        }, $nombreArchivo, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function celdaSegura(mixed $valor): mixed
    {
        if (is_string($valor) && $valor !== '' && in_array($valor[0], ['=', '+', '-', '@'], true)) {
            return "'".$valor;
        }

        return $valor;
    }
}
