<?php

namespace Database\Seeders;

use App\Models\Bloqueo;
use App\Models\Box;
use App\Models\Cita;
use App\Models\Doctor;
use App\Models\Paciente;
use App\Models\Tratamiento;
use App\Services\CitaService;
use App\Services\PresupuestoService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgendaFinDeAnoSeeder extends Seeder
{
    public const DESDE = '2026-11-24';

    public const HASTA = '2026-12-31';

    public const FERIADOS = [
        '2026-12-08' => 'Inmaculada Concepción',
        '2026-12-25' => 'Navidad',
    ];

    private const HORAS = ['09:00', '10:30', '12:00', '15:00', '16:30'];

    public function run(CitaService $agenda, PresupuestoService $presupuestos): void
    {
        $desde = max(today()->toDateString(), self::DESDE);
        if ($desde > self::HASTA) {
            return;
        }

        $cantidades = DB::transaction(function () use ($desde, $agenda, $presupuestos) {
            $doctores = Doctor::with('horarios')->where('activo', true)
                ->whereHas('usuario', fn ($q) => $q->where('activo', true)
                    ->whereIn('email', ['camila@dientefeliz.test', 'matias@dientefeliz.test']))
                ->orderBy('id')->lockForUpdate()->get();
            $boxes = Box::where('activo', true)->orderBy('id')->get();
            $pacientes = Paciente::where('activo', true)
                ->whereIn('rut', [...PacienteSeeder::RUT_DEMO, ...DemoSeeder::rutsDemostracion()])
                ->orderBy('id')->pluck('id');
            $tratamientos = Tratamiento::where('activo', true)->orderBy('id')->pluck('id');
            $cantidades = ['citas' => 0, 'presupuestos' => 0, 'abonos' => 0, 'feriados' => 0];
            if ($doctores->isEmpty() || $boxes->isEmpty() || $pacientes->isEmpty()) {
                return $cantidades;
            }

            foreach (self::FERIADOS as $fecha => $nombre) {
                if ($fecha >= $desde && ! Bloqueo::whereNull('doctor_id')->whereNull('box_id')
                    ->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->exists()) {
                    Bloqueo::create([
                        'fecha_inicio' => $fecha, 'fecha_fin' => $fecha, 'motivo' => 'Feriado: '.$nombre,
                    ]);
                    $cantidades['feriados']++;
                }
            }

            $ahora = now();
            for ($dia = today()->setDateFrom($desde); $dia->toDateString() <= self::HASTA; $dia->addDay()) {
                $fecha = $dia->toDateString();
                if ($dia->isWeekend() || isset(self::FERIADOS[$fecha])) {
                    continue;
                }

                foreach ($doctores as $indice => $doctor) {
                    foreach (self::HORAS as $turno => $hora) {
                        $orden = $dia->dayOfYear * 17 + $indice * 5 + $turno;
                        $inicio = $dia->copy()->setTimeFromTimeString($hora);
                        $duracion = Cita::DURACIONES[$orden % count(Cita::DURACIONES)];
                        $fin = $inicio->copy()->addMinutes($duracion);
                        if ($inicio->lte($ahora) || ! $doctor->horarios->contains(fn ($horario) =>
                            $horario->dia_semana === $dia->dayOfWeekIso
                            && $horario->hora_inicio <= $inicio->format('H:i:s')
                            && $horario->hora_fin >= $fin->format('H:i:s'))) {
                            continue;
                        }

                        $paciente = $pacientes[$orden % $pacientes->count()];
                        $cita = $this->reservar($agenda, $doctor, $paciente, $inicio, $duracion, $boxes, $indice);

                        if ($cita === null) {
                            continue;
                        }

                        $cantidades['citas']++;
                        if ($orden % 3 === 0) {
                            $agenda->cambiarEstado($cita, 'confirmada');
                        }
                        if ($orden % 7 !== 0 || $tratamientos->isEmpty()
                            || $ahora->isWeekend() || isset(self::FERIADOS[$ahora->toDateString()])) {
                            continue;
                        }

                        $presupuesto = $presupuestos->crear([
                            'paciente_id' => $paciente, 'doctor_id' => $doctor->id,
                            'cantidades' => [$tratamientos[intdiv($orden, 7) % $tratamientos->count()] => 1],
                        ]);
                        $cantidades['presupuestos']++;
                        if ($orden % 14 === 0) {
                            $presupuestos->aceptar($presupuesto);
                            $abono = floor($presupuesto->saldoPendiente() / 4);
                            if ($abono > 0) {
                                $presupuestos->registrarPago($presupuesto, $abono, $ahora->toDateString(), 'transferencia');
                                $cantidades['abonos']++;
                            }
                        }
                    }
                }
            }

            return $cantidades;
        });

        $this->command?->info(sprintf(
            'Datos de fin de año: %d citas, %d presupuestos, %d abonos y %d bloqueos de feriado nuevos.',
            $cantidades['citas'],
            $cantidades['presupuestos'],
            $cantidades['abonos'],
            $cantidades['feriados'],
        ));
    }

    private function reservar(
        CitaService $agenda,
        Doctor $doctor,
        int $paciente,
        Carbon $inicio,
        int $duracion,
        Collection $boxes,
        int $indice,
    ): ?Cita {
        // Un turno de demostración cancelado sigue contando al repetir el seeder.
        if ($doctor->citas()->where('hora_inicio', $inicio)->exists()) {
            return null;
        }

        $fin = $inicio->copy()->addMinutes($duracion);
        if (Cita::where('paciente_id', $paciente)->whereNotIn('estado', Cita::ESTADOS_LIBERAN_HORARIO)
            ->where('hora_inicio', '<', $fin)->where('hora_fin', '>', $inicio)->exists()) {
            return null;
        }

        for ($alternativa = 0; $alternativa < $boxes->count(); $alternativa++) {
            $box = $boxes[($inicio->dayOfYear + $indice + $alternativa) % $boxes->count()];
            try {
                return $agenda->agendar([
                    'paciente_id' => $paciente, 'doctor_id' => $doctor->id, 'box_id' => $box->id,
                    'fecha' => $inicio->toDateString(), 'hora' => $inicio->format('H:i'), 'duracion' => $duracion,
                ]);
            } catch (ValidationException) {
                // El box o el profesional está ocupado o bloqueado en este turno.
            }
        }

        return null;
    }
}
