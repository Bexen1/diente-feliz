<?php

namespace Tests\Feature;

use App\Models\Bloqueo;
use App\Models\Cita;
use App\Models\Pago;
use App\Models\Presupuesto;
use Carbon\Carbon;
use Database\Seeders\AgendaFinDeAnoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaFinDeAnoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_extiende_la_agenda_sin_duplicar_ni_ocupar_feriados_o_bloqueos(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 17:00', 'America/Santiago'));
        $ultimaCita = Cita::max('id');
        $presupuestos = Presupuesto::count();
        $pagos = Pago::count();

        Bloqueo::create([
            'doctor_id' => 2, 'fecha_inicio' => '2026-11-30', 'fecha_fin' => '2026-12-04', 'motivo' => 'Vacaciones',
        ]);
        Bloqueo::create([
            'box_id' => 1, 'fecha_inicio' => '2026-12-09', 'fecha_fin' => '2026-12-09', 'motivo' => 'Mantención',
        ]);

        $this->seed(AgendaFinDeAnoSeeder::class);
        $citas = Cita::where('id', '>', $ultimaCita)->orderBy('hora_inicio')->get();
        $this->assertSame('2026-11-24', $citas->first()->hora_inicio->toDateString());
        $this->assertSame('2026-12-31', $citas->last()->hora_inicio->toDateString());
        $this->assertSame(26, $citas->map(fn ($cita) => $cita->hora_inicio->toDateString())->unique()->count());
        $this->assertTrue($citas->every(fn ($cita) => ! $cita->hora_inicio->isWeekend()
            && ! isset(AgendaFinDeAnoSeeder::FERIADOS[$cita->hora_inicio->toDateString()])
            && in_array($cita->estado, ['agendada', 'confirmada'], true)));
        $this->assertFalse($citas->contains(fn ($cita) => $cita->doctor_id === 2
            && $cita->hora_inicio->toDateString() >= '2026-11-30' && $cita->hora_inicio->toDateString() <= '2026-12-04'));
        $this->assertFalse($citas->contains(fn ($cita) => $cita->box_id === 1 && $cita->hora_inicio->toDateString() === '2026-12-09'));
        $this->assertDatabaseHas('bloqueos', [
            'doctor_id' => null, 'box_id' => null, 'fecha_inicio' => '2026-12-25', 'fecha_fin' => '2026-12-25',
        ]);
        $this->assertGreaterThan($presupuestos, Presupuesto::count());
        $this->assertGreaterThan($pagos, Pago::count());
        $this->assertFalse(Pago::where('fecha', '>', today())->exists());

        $totales = [Cita::count(), Presupuesto::count(), Pago::count(), Bloqueo::count()];
        $this->seed(AgendaFinDeAnoSeeder::class);
        $this->assertSame($totales, [Cita::count(), Presupuesto::count(), Pago::count(), Bloqueo::count()]);
    }
}
