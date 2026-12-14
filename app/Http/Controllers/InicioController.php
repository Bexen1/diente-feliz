<?php

namespace App\Http\Controllers;

use App\Services\AlertaService;

class InicioController extends Controller
{
    public function __invoke(AlertaService $alertas)
    {
        $usuario = auth()->user();

        return view('inicio', [
            'alertas' => $alertas->paraUsuario($usuario),
            'proximaCita' => $alertas->proximaCita($usuario),
        ]);
    }
}
