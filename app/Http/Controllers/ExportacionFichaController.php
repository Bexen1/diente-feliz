<?php

namespace App\Http\Controllers;

use App\Http\Requests\FichaVerRequest;
use App\Models\Paciente;
use App\Services\AuditoriaService;
use App\Services\ExportacionFichaService;
use App\Services\PdfService;

class ExportacionFichaController extends Controller
{
    public function __construct(private ExportacionFichaService $exportacion) {}

    public function imprimir(Paciente $paciente)
    {
        $datos = $this->exportacion->datos($paciente);
        AuditoriaService::registrar('exportar', 'pacientes', $paciente->id, null, ['formato' => 'imprimible']);

        return view('fichas.exportar', ['paciente' => $paciente, 'datos' => $datos]);
    }

    public function pdf(Paciente $paciente)
    {
        $datos = $this->exportacion->datos($paciente);
        AuditoriaService::registrar('exportar', 'pacientes', $paciente->id, null, ['formato' => 'pdf']);

        return app(PdfService::class)->descargar('pdf.ficha', ['datos' => $datos], 'ficha-'.$paciente->rut.'-'.now()->format('Ymd').'.pdf');
    }

    public function descargar(Paciente $paciente)
    {
        $datos = $this->exportacion->datos($paciente);
        AuditoriaService::registrar('exportar', 'pacientes', $paciente->id, null, ['formato' => 'json']);

        $nombre = 'ficha-'.$paciente->rut.'-'.now()->format('Ymd').'.json';

        return response()->json($datos, 200, [
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function seccion(FichaVerRequest $request, Paciente $paciente, string $seccion, string $formato, PdfService $pdf)
    {
        abort_unless(isset(ExportacionFichaService::SECCIONES[$seccion]), 404);
        $pieza = $request->validated('pieza');
        $datos = $this->exportacion->seccion($paciente, $seccion, $pieza === null ? null : (int) $pieza);
        $archivo = 'ficha-'.$seccion.'-'.$paciente->rut.'-'.now()->format('Ymd').'.pdf';
        $orientacion = in_array($seccion, ['odontograma', 'radiografias'], true) ? 'landscape' : 'portrait';

        AuditoriaService::registrar('exportar', 'pacientes', $paciente->id, null, [
            'formato' => $formato, 'seccion' => $seccion, 'pieza' => $datos['pieza'],
        ]);

        $respuesta = $formato === 'imprimir'
            ? $pdf->vistaImprimible('pdf.ficha-seccion', $datos, $archivo, $orientacion)
            : $pdf->descargar('pdf.ficha-seccion', $datos, $archivo, $orientacion);

        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }
}
