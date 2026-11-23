<?php

namespace App\Policies;

use App\Models\Cita;
use App\Models\Usuario;

class CitaPolicy
{
    public function ver(Usuario $usuario, Cita $cita): bool
    {
        return $this->agendarPara($usuario, $cita->doctor_id);
    }

    public function modificar(Usuario $usuario, Cita $cita): bool
    {
        return $this->agendarPara($usuario, $cita->doctor_id);
    }

    public function registrarAtencion(Usuario $usuario, Cita $cita): bool
    {
        return $usuario->puede('fichas.gestionar')
            && ($usuario->esAdministrador() || ($usuario->doctor?->id === $cita->doctor_id
                && ($usuario->sucursal_clinica_id === null || $usuario->sucursal_clinica_id === $cita->box->sucursal_id)));
    }

    public function agendarPara(Usuario $usuario, int $doctorId): bool
    {
        return $usuario->veTodaLaAgenda()
            || ($usuario->doctor !== null && $doctorId === $usuario->doctor->id);
    }
}
