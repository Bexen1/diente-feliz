<?php

namespace App\Policies;

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Usuario;

class PacientePolicy
{
    public function verFicha(Usuario $usuario, Paciente $paciente): bool
    {
        return $usuario->puede('fichas.gestionar') && $this->tieneAcceso($usuario, $paciente);
    }

    public function exportarFicha(Usuario $usuario, Paciente $paciente): bool
    {
        return $usuario->puede('fichas.exportar') && $this->tieneAcceso($usuario, $paciente);
    }

    public function antecedentes(Usuario $usuario, Paciente $paciente): bool
    {
        return $usuario->puede('pacientes.salud') && $this->tieneAcceso($usuario, $paciente);
    }

    public function registrarPlan(Usuario $usuario, Paciente $paciente): bool
    {
        return $usuario->puede('plan.registrar') && $this->tieneAcceso($usuario, $paciente);
    }

    private function tieneAcceso(Usuario $usuario, Paciente $paciente): bool
    {
        if ($usuario->esAdministrador() || ! $paciente->exists) {
            return true;
        }

        $doctor = $usuario->doctor?->id;
        $sucursal = $usuario->sucursal_clinica_id;
        if (! $doctor && ! $sucursal) {
            return ! $usuario->esDentista();
        }

        if ($paciente->citas()->whereNotIn('estado', Cita::ESTADOS_LIBERAN_HORARIO)
            ->when($doctor, fn ($q) => $q->where('doctor_id', $doctor))
            ->when($sucursal, fn ($q) => $q->whereHas('box', fn ($b) => $b->where('sucursal_id', $sucursal)))
            ->exists()) {
            return true;
        }

        return $sucursal === null && $doctor !== null
            && ($paciente->ficha()->whereHas('evoluciones', fn ($q) => $q->where('doctor_id', $doctor))->exists()
                || $paciente->presupuestos()->where('doctor_id', $doctor)->exists());
    }
}
