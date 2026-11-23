<?php

namespace App\Console\Commands;

use App\Models\Cita;
use App\Services\RecordatorioCitaService;
use Illuminate\Console\Command;

class EnviarRecordatoriosCommand extends Command
{
    protected $signature = 'citas:recordatorios';

    protected $description = 'Envía recordatorios autorizados para citas sin confirmar de las próximas 24 horas';

    public function handle(RecordatorioCitaService $recordatorios): int
    {
        if (! config('recordatorios.automaticos')) {
            return self::SUCCESS;
        }

        $enviados = 0;
        $fallidos = 0;
        Cita::whereIn('estado', RecordatorioCitaService::PENDIENTES)
            ->where('hora_inicio', '>', now())->where('hora_inicio', '<=', now()->addDay())
            ->whereHas('paciente', fn ($q) => $q->whereNotNull('canal_recordatorios'))
            ->chunkById(100, function ($citas) use ($recordatorios, &$enviados, &$fallidos) {
                foreach ($citas as $cita) {
                    $registro = $recordatorios->enviar($cita);
                    $enviados += (int) ($registro?->estado === 'enviado');
                    $fallidos += (int) ($registro !== null && $registro->estado !== 'enviado');
                }
            });

        $this->info("Recordatorios aceptados: {$enviados}. Con incidencias de envío: {$fallidos}.");

        return $fallidos > 0 ? self::FAILURE : self::SUCCESS;
    }
}
