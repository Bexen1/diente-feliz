<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Presupuesto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusquedaPacienteTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $nombre): Usuario
    {
        return Usuario::where('email', "$nombre@dientefeliz.test")->sole();
    }

    public function test_busqueda_distingue_homonimos_por_rut_y_respeta_filtros_de_agenda(): void
    {
        $primera = Cita::findOrFail(1);
        $segunda = Cita::findOrFail(2);
        $segunda->paciente->update(['nombre' => $primera->paciente->nombre]);
        $dia = $primera->hora_inicio->toDateString();
        $rut = str_replace('-', '', $segunda->paciente->rut);

        $this->actingAs($this->usuario('valentina'))->get(route('pacientes.index', ['buscar' => 'maria']))
            ->assertOk()->assertViewHas('pacientes', fn ($pacientes) => $pacientes->total() === 2);
        $this->get(route('citas.index', ['fecha' => $dia, 'buscar' => 'Maria']))
            ->assertOk()->assertViewHas('citas', fn ($citas) => $citas->modelKeys() === [$primera->id, $segunda->id])
            ->assertDontSee('class="agenda-celda"', false);

        $contexto = ['fecha' => $dia, 'vista' => 'semana', 'buscar' => $rut];
        $this->get(route('citas.index', $contexto))->assertOk()
            ->assertViewHas('citas', fn ($citas) => $citas->modelKeys() === [$segunda->id])
            ->assertSee(route('citas.show', ['cita' => $segunda, 'agenda' => $contexto]));
        $this->get(route('citas.show', ['cita' => $segunda, 'agenda' => $contexto]))
            ->assertOk()->assertSee(route('citas.index', $contexto));

        $this->actingAs($primera->doctor->usuario)->get(route('citas.index', $contexto))
            ->assertOk()->assertViewHas('citas', fn ($citas) => $citas->isEmpty());
    }

    public function test_lista_de_espera_y_seguimiento_filtran_antes_de_paginar(): void
    {
        $primero = Paciente::findOrFail(1);
        $segundo = Paciente::findOrFail(2);
        $primero->citas()->where('hora_inicio', '>=', now())->update(['estado' => 'cancelada']);
        $this->actingAs($this->usuario('valentina'));
        foreach ([$primero, $segundo] as $paciente) {
            $this->post(route('lista-espera.store'), ['paciente_id' => $paciente->id])->assertSessionHasNoErrors();
        }

        $rutaLista = route('lista-espera.index', ['estado' => 'pendiente', 'buscar' => '12.345.678-5']);
        $this->get($rutaLista)->assertOk()->assertViewHas('solicitudes', fn ($solicitudes) => $solicitudes->total() === 1
            && $solicitudes->first()->paciente_id === $primero->id);
        $this->get(route('seguimiento.index', ['buscar' => 'contreras']))
            ->assertOk()->assertViewHas('pacientes', fn ($pacientes) => $pacientes->total() === 1 && $pacientes->first()->is($primero));
        $this->get(route('seguimiento.index', ['buscar' => $segundo->rut]))
            ->assertOk()->assertViewHas('pacientes', fn ($pacientes) => $pacientes->total() === 0);
    }

    public function test_notificaciones_combinan_paciente_tipo_y_lectura(): void
    {
        $this->actingAs($this->usuario('valentina'));
        foreach ([1, 2] as $id) {
            $this->patch(route('citas.estado', $id), ['estado' => 'confirmada'])->assertSessionHasNoErrors();
        }
        $cita = Cita::findOrFail(2);
        $rut = str_replace('-', '', $cita->paciente->rut);
        $filtros = ['filtro' => 'no-leidas', 'tipo' => 'cambiar_estado', 'buscar' => $rut];
        $this->get(route('notificaciones.index', $filtros))->assertOk()
            ->assertViewHas('notificaciones', fn ($eventos) => $eventos->pluck('registro_id')->all() === [$cita->id])
            ->assertSee(route('notificaciones.index', ['tipo' => 'cambiar_estado', 'buscar' => $rut]));
    }

    public function test_presupuestos_y_reportes_mantienen_busqueda_al_exportar(): void
    {
        $primero = Presupuesto::findOrFail(1);
        $segundo = $primero->replicate()->fill(['paciente_id' => Paciente::findOrFail(2)->id]);
        $segundo->save();
        $this->actingAs($this->usuario('admin'));
        $this->get(route('presupuestos.index', ['estado' => 'aceptado', 'buscar' => '123456785']))
            ->assertOk()->assertViewHas('presupuestos', fn ($presupuestos) => $presupuestos->total() === 1 && $presupuestos->first()->is($primero));

        $filtros = [
            'tipo' => 'saldos', 'desde' => $primero->created_at->toDateString(), 'hasta' => $primero->created_at->toDateString(),
            'buscar' => '12.345.678-5',
        ];
        $this->get(route('reportes.index', $filtros))->assertOk()
            ->assertViewHas('reporte', fn ($reporte) => array_column($reporte['filas'], 1) === [$primero->id])
            ->assertSee(route('reportes.index', $filtros + ['formato' => 'xlsx']));
        $csv = $this->get(route('reportes.index', $filtros + ['formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($primero->paciente->nombre, $csv);
        $this->assertStringNotContainsString($segundo->paciente->nombre, $csv);
        $this->assertStringContainsString('12.345.678-5', $csv);

        $filtros['tipo'] = 'pacientes';
        $this->get(route('reportes.index', $filtros))->assertOk()->assertViewHas('reporte',
            fn ($reporte) => array_column($reporte['filas'], 0) === [$primero->paciente->rut]);
    }
}
