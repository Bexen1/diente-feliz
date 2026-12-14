<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Cita;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\SeguimientoPaciente;
use App\Models\Usuario;
use App\Models\VistaReporte;
use App\Services\ReporteExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PharData;
use Tests\TestCase;

class ReportesOperativosTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $nombre): Usuario
    {
        return Usuario::where('email', "$nombre@dientefeliz.test")->sole();
    }

    public function test_seguimiento_se_asigna_registra_contacto_y_evitan_duplicados(): void
    {
        $cita = Cita::findOrFail(1);
        $this->travelTo($cita->hora_inicio->copy()->subMinute());
        $paciente = $cita->paciente;
        $paciente->citas()->where('hora_inicio', '>=', now())->update(['estado' => 'cancelada']);
        $recepcion = $this->usuario('valentina');
        $colega = $recepcion->replicate()->fill(['email' => 'otra-recepcion@dientefeliz.test']);
        $colega->save();
        $ruta = route('seguimiento.index');
        $accion = route('seguimiento.update', $paciente);
        $agenda = route('citas.index', ['rut' => $paciente->rut]).'#form-cita';

        $this->actingAs($this->usuario('admin'))->get(route('reportes.index', ['tipo' => 'tratamientos', 'sin_proxima_cita' => 1]))
            ->assertOk()->assertSee($accion)->assertSee($agenda);
        $this->actingAs($recepcion)->get($ruta)->assertOk()->assertSee($paciente->nombre)->assertSee($agenda);
        $this->from($ruta)->post($accion, ['accion' => 'tomar'])->assertSessionHasNoErrors();
        $this->actingAs($colega)->from($ruta)->post($accion, ['accion' => 'tomar'])->assertSessionHasErrors('seguimiento');
        $this->from($ruta)->post($accion, ['accion' => 'contactar'])->assertSessionHasErrors('seguimiento');
        $this->actingAs($recepcion)->from($ruta)->post($accion, ['accion' => 'contactar'])->assertSessionHasNoErrors();
        $this->post($accion, ['accion' => 'contactar'])->assertSessionHasNoErrors();
        $this->assertSame($recepcion->id, SeguimientoPaciente::where('paciente_id', $paciente->id)->sole()->contactado_por);
        $this->assertSame(1, AuditoriaLog::where('accion', 'contactar_seguimiento')->count());
        $this->get($ruta)->assertViewHas('pacientes', fn ($pacientes) => ! $pacientes->contains($paciente));
        $this->get(route('seguimiento.index', ['estado' => 'contactados']))->assertSee($accion);
        $this->post($accion, ['accion' => 'reabrir'])->assertSessionHasNoErrors();
        $this->actingAs($colega)->post($accion, ['accion' => 'contactar'])->assertSessionHasNoErrors();
        $this->assertSame($colega->id, SeguimientoPaciente::where('paciente_id', $paciente->id)->sole()->contactado_por);

        $cita->refresh()->update(['estado' => 'agendada']);
        $this->get(route('seguimiento.index', ['estado' => 'todos']))
            ->assertViewHas('pacientes', fn ($pacientes) => ! $pacientes->contains($paciente));
        $this->actingAs($this->usuario('camila'))->get($ruta)->assertForbidden();
    }

    public function test_vistas_son_personales_y_recalculan_el_periodo_relativo(): void
    {
        $admin = $this->usuario('admin');
        $recepcion = $this->usuario('valentina');
        $recepcion->rol->permisos()->attach(Permiso::where('clave', 'reportes.ver')->value('id'));
        $datos = ['nombre' => 'Mi caja diaria', 'periodo' => 'hoy', 'tipo' => 'caja'];
        $this->actingAs($admin)->post(route('reportes.vistas.store'), $datos)->assertSessionHasNoErrors();
        $this->post(route('reportes.vistas.store'), $datos)->assertSessionHasNoErrors();
        $vista = VistaReporte::where('usuario_id', $admin->id)->sole();
        $this->get(route('reportes.index'))->assertSee($vista->nombre);

        $this->travelTo(today()->addDays(2));
        $fecha = today()->toDateString();
        $abrir = route('reportes.vistas.show', $vista);
        $eliminar = route('reportes.vistas.destroy', $vista);
        $this->get($abrir)->assertRedirect(route('reportes.index', ['desde' => $fecha, 'hasta' => $fecha, 'tipo' => 'caja']));

        $this->actingAs($recepcion)->get($abrir)->assertNotFound();
        $this->delete($eliminar)->assertNotFound();
        $this->actingAs($admin)->from(route('reportes.index'))->delete($eliminar)->assertRedirect(route('reportes.index'));
        $this->assertModelMissing($vista);
    }

    public function test_excel_contiene_todas_las_filas_y_el_resumen_aunque_se_abra_desde_pagina_dos(): void
    {
        $dia = today()->subYears(2)->toDateString();
        Pago::insert(array_fill(0, 27, [
            'presupuesto_id' => 1, 'fecha' => $dia, 'monto' => 3000, 'estado' => 'vigente', 'metodo' => 'debito',
        ]));
        $filtros = ['tipo' => 'ventas', 'desde' => $dia, 'hasta' => $dia, 'solo_vigentes' => 1];
        $this->actingAs($this->usuario('admin'))->get(route('reportes.index', $filtros + ['page' => 2]))
            ->assertOk()->assertViewHas('filasPagina', fn ($paginas) => $paginas->count() === 2 && $paginas->total() === 27)
            ->assertSee(route('reportes.index', $filtros + ['formato' => 'xlsx']));
        $respuesta = $this->get(route('reportes.index', $filtros + ['formato' => 'xlsx', 'page' => 2]))
            ->assertOk()->assertHeader('Content-Type', ReporteExcelService::MIME);

        $base = tempnam(sys_get_temp_dir(), 'df-prueba-');
        $ruta = $base.'.zip';
        try {
            file_put_contents($ruta, $respuesta->getContent());
            $zip = new PharData($ruta);
            $libro = simplexml_load_string($zip['xl/workbook.xml']->getContent());
            $this->assertSame('Resumen', (string) $libro->sheets->sheet[0]['name']);
            $this->assertSame('Detalle', (string) $libro->sheets->sheet[1]['name']);
            $resumen = $zip['xl/worksheets/sheet1.xml']->getContent();
            $detalle = simplexml_load_string($zip['xl/worksheets/sheet2.xml']->getContent());
            $this->assertStringContainsString('<v>27</v>', $resumen);
            $this->assertCount(28, $detalle->sheetData->row);
            $this->assertSame(3000, (int) $detalle->sheetData->row[27]->c[5]->v);
        } finally {
            unset($zip);
            if (is_file($ruta)) {
                unlink($ruta);
            }
            unlink($base);
        }
    }
}
