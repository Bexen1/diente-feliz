<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Usuario;
use App\Services\ExportacionFichaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $nombre): Usuario
    {
        return Usuario::where('email', "$nombre@dientefeliz.test")->first();
    }

    private function esPdf($respuesta, string $archivo): void
    {
        $respuesta->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$archivo.'"');
        $this->assertStringStartsWith('%PDF-', $respuesta->getContent());
    }

    public function test_dentista_descarga_la_ficha_en_pdf_y_queda_auditado(): void
    {
        $paciente = Paciente::find(1);

        $this->esPdf($this->actingAs($this->usuario('camila'))->get('/pacientes/1/ficha/exportar/pdf'),
            'ficha-'.$paciente->rut.'-'.now()->format('Ymd').'.pdf');

        $registro = AuditoriaLog::where('accion', 'exportar')->latest('id')->first();
        $this->assertSame('pdf', $registro->payload_cambios_json['despues']['formato']);
    }

    public function test_recepcionista_no_descarga_la_ficha(): void
    {
        $this->actingAs($this->usuario('valentina'))->get('/pacientes/1/ficha/exportar/pdf')->assertForbidden();
    }

    public function test_reporte_en_pdf(): void
    {
        $desde = now()->startOfMonth()->toDateString();
        $hasta = now()->endOfMonth()->toDateString();

        $this->esPdf(
            $this->actingAs($this->usuario('admin'))->get("/reportes?tipo=ventas&desde={$desde}&hasta={$hasta}&formato=pdf"),
            'reporte-ventas-'.now()->startOfMonth()->format('Ymd').'-'.now()->endOfMonth()->format('Ymd').'.pdf'
        );
    }

    public function test_orden_de_tratamiento_y_comprobante_en_pdf(): void
    {
        $this->esPdf($this->actingAs($this->usuario('valentina'))->get('/presupuestos/1/pdf'), 'orden-tratamiento-1.pdf');

        $pago = Pago::first();
        $this->esPdf($this->actingAs($this->usuario('valentina'))->get("/pagos/{$pago->id}/comprobante/pdf"),
            'comprobante-'.str_pad($pago->id, 6, '0', STR_PAD_LEFT).'.pdf');
    }

    public function test_las_pantallas_ofrecen_descargar_pdf(): void
    {
        $this->actingAs($this->usuario('camila'))->get('/pacientes/1/ficha')
            ->assertSee(route('fichas.exportar.pdf', 1))
            ->assertSee(route('fichas.exportar.seccion', [1, 'odontograma', 'pdf']))
            ->assertSee(route('fichas.exportar.seccion', [1, 'radiografias', 'imprimir']));
        $this->get('/pacientes/1/ficha?pieza=16')
            ->assertSee(route('fichas.exportar.seccion', [1, 'historial-odontograma', 'pdf', 'pieza' => 16]));
        $this->actingAs($this->usuario('admin'))->get('/reportes')
            ->assertSee('formato=pdf', false);
    }

    public function test_exporta_solo_la_seccion_elegida_y_respeta_sus_permisos(): void
    {
        $paciente = Paciente::findOrFail(1);
        $this->actingAs($this->usuario('camila'));
        $archivo = 'ficha-odontograma-'.$paciente->rut.'-'.now()->format('Ymd').'.pdf';
        $ruta = '/pacientes/1/ficha/exportar/seccion/odontograma';
        $this->esPdf($this->get($ruta.'/pdf'), $archivo);
        $this->get($ruta.'/imprimir')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="'.$archivo.'"');

        $datos = app(ExportacionFichaService::class)->seccion($paciente, 'odontograma', null);
        $this->view('pdf.ficha-seccion', $datos)
            ->assertSee('Hallazgos registrados')
            ->assertDontSee('Alergia a la penicilina')
            ->assertDontSee('Historial de citas');

        $this->get('/pacientes/1/ficha/exportar/seccion/desconocida/pdf')->assertNotFound();
        $this->actingAs($this->usuario('valentina'))->get($ruta.'/pdf')->assertForbidden();
    }

    public function test_pdf_de_radiografias_incluye_la_imagen_privada(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGNY0Z4JRAwQCgAtqgZhAsCnIAAAAABJRU5ErkJggg==');
        $this->actingAs($this->usuario('camila'))->post('/pacientes/1/ficha/radiografias', [
            'archivo' => UploadedFile::fake()->createWithContent('panoramica.png', $png),
            'fecha_radiografia' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $respuesta = $this->get('/pacientes/1/ficha/exportar/seccion/radiografias/pdf')->assertOk();
        $this->assertTrue(str_contains($respuesta->getContent(), '/Subtype /Image'), 'El PDF debe contener la imagen incrustada.');
    }
}
