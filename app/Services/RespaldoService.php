<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PharData;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class RespaldoService
{
    public const TABLAS_CONTROL = ['pacientes', 'fichas_clinicas', 'citas', 'evoluciones', 'radiografias', 'presupuestos', 'pagos', 'auditoria_logs', 'recordatorios_cita'];

    public function crear(): array
    {
        $carpeta = config('respaldos.carpeta');
        File::ensureDirectoryExists($carpeta);
        $temporal = $carpeta.DIRECTORY_SEPARATOR.'tmp-'.uniqid();
        File::ensureDirectoryExists($temporal);

        try {
            $volcado = $temporal.DIRECTORY_SEPARATOR.'base.dump';
            [$conteos, $referencias] = DB::transaction(function () use ($volcado) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
                $snapshot = DB::selectOne('SELECT pg_export_snapshot() AS id')->id;
                $this->ejecutar('pg_dump', ['-F', 'c', '--no-owner', '--snapshot='.$snapshot, '-f', $volcado, $this->conexion()['database']]);

                return [$this->conteos(DB::connection()), DB::table('radiografias')->distinct()->pluck('ruta_archivo')->all()];
            });

            $manifiesto = [
                'creado' => now()->format('Y-m-d H:i:s'),
                'base' => $this->conexion()['database'],
                'conteos' => $conteos,
            ];

            $tar = new PharData($temporal.DIRECTORY_SEPARATOR.'respaldo.tar');
            $tar->addFile($volcado, 'base.dump');
            $huellas = [];
            foreach (Storage::disk('local')->allFiles('radiografias') as $archivo) {
                $ruta = Storage::disk('local')->path($archivo);
                $tar->addFile($ruta, $archivo);
                $huellas[$archivo] = hash_file('sha256', $ruta);
            }
            $manifiesto['radiografias'] = count($huellas);
            $manifiesto['sha256_radiografias'] = $huellas;
            $manifiesto['radiografias_referenciadas'] = count($referencias);
            $manifiesto['radiografias_faltantes'] = count(array_diff($referencias, array_keys($huellas)));
            $tar->addFromString('manifiesto.json', json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            $destino = $carpeta.DIRECTORY_SEPARATOR.'respaldo-'.now()->format('Ymd-His-u').'.enc';
            File::put($temporal.DIRECTORY_SEPARATOR.'respaldo.enc', Crypt::encryptString(File::get($temporal.DIRECTORY_SEPARATOR.'respaldo.tar')));
            if (! File::move($temporal.DIRECTORY_SEPARATOR.'respaldo.enc', $destino)) {
                throw new RuntimeException('No se pudo guardar el respaldo cifrado.');
            }
            $externo = $this->copiarFuera($destino);

            $this->rotar();

            return ['archivo' => $destino, 'tamano' => File::size($destino), 'manifiesto' => $manifiesto, 'externo' => $externo];
        } finally {
            File::deleteDirectory($temporal);
        }
    }

    public function restaurar(string $archivo, string $baseDestino, ?string $directorioRadiografias = null): array
    {
        if ($baseDestino === $this->conexion()['database']) {
            throw new RuntimeException('La prueba de restauración no puede usar la base de datos en uso.');
        }

        $carpeta = config('respaldos.carpeta');
        $temporal = $carpeta.DIRECTORY_SEPARATOR.'restaurar-'.uniqid();
        File::ensureDirectoryExists($temporal);
        $baseCreada = false;

        try {
            if ($directorioRadiografias !== null) {
                $directorioRadiografias = $this->validarDirectorio($directorioRadiografias);
            }
            if (str_starts_with($archivo, 's3://')) {
                $remoto = rtrim((string) config('respaldos.destino_externo'), '/').'/';
                if (! str_starts_with($remoto, 's3://') || ! str_starts_with($archivo, $remoto)) {
                    throw new RuntimeException('El respaldo S3 debe pertenecer al destino configurado.');
                }
                $local = $temporal.DIRECTORY_SEPARATOR.'descarga.enc';
                $this->copiarS3($archivo, $local);
                $archivo = $local;
            }
            File::put($temporal.DIRECTORY_SEPARATOR.'respaldo.tar', Crypt::decryptString(File::get($archivo)));
            (new PharData($temporal.DIRECTORY_SEPARATOR.'respaldo.tar'))->extractTo($temporal.DIRECTORY_SEPARATOR.'contenido');

            $contenido = $temporal.DIRECTORY_SEPARATOR.'contenido';
            $manifiesto = json_decode(File::get($contenido.DIRECTORY_SEPARATOR.'manifiesto.json'), true, flags: JSON_THROW_ON_ERROR);

            $this->crearBaseNueva($baseDestino);
            $baseCreada = true;
            $this->ejecutar('pg_restore', ['--exit-on-error', '--no-owner', '-d', $baseDestino, $contenido.DIRECTORY_SEPARATOR.'base.dump']);

            config(['database.connections.restauracion' => array_merge($this->conexion(), ['database' => $baseDestino])]);
            DB::purge('restauracion');
            $conexion = DB::connection('restauracion');
            $restaurados = $this->conteos($conexion, array_keys($manifiesto['conteos']));
            $referencias = isset($manifiesto['radiografias_referenciadas'])
                ? $conexion->table('radiografias')->distinct()->pluck('ruta_archivo')->all() : [];
            DB::disconnect('restauracion');

            $radiografias = File::isDirectory($contenido.DIRECTORY_SEPARATOR.'radiografias')
                ? count(File::allFiles($contenido.DIRECTORY_SEPARATOR.'radiografias'))
                : 0;

            $comparacion = [];
            foreach ($manifiesto['conteos'] as $tabla => $esperado) {
                $comparacion[$tabla] = ['respaldo' => $esperado, 'restaurado' => $restaurados[$tabla] ?? 0];
            }
            $comparacion['radiografias (archivos)'] = ['respaldo' => $manifiesto['radiografias'], 'restaurado' => $radiografias];
            if (isset($manifiesto['sha256_radiografias'])) {
                $validas = 0;
                foreach ($manifiesto['sha256_radiografias'] as $ruta => $huella) {
                    $imagen = $contenido.DIRECTORY_SEPARATOR.$ruta;
                    $validas += (int) (is_file($imagen) && hash_equals($huella, hash_file('sha256', $imagen)));
                }
                $comparacion['radiografias (SHA-256)'] = ['respaldo' => $manifiesto['radiografias'], 'restaurado' => $validas];
            }
            if (isset($manifiesto['radiografias_referenciadas'])) {
                $comparacion['radiografias (referencias)'] = [
                    'respaldo' => $manifiesto['radiografias_referenciadas'],
                    'restaurado' => count(array_intersect($referencias, array_keys($manifiesto['sha256_radiografias']))),
                ];
            }

            $correcta = collect($comparacion)->every(fn ($fila) => $fila['respaldo'] === $fila['restaurado']);
            if (! $correcta) {
                $this->eliminarBase($baseDestino);
                $baseCreada = false;
            }
            if ($correcta && $directorioRadiografias !== null) {
                $this->publicarRadiografias($contenido.DIRECTORY_SEPARATOR.'radiografias', $directorioRadiografias, $radiografias);
            }

            return [
                'manifiesto' => $manifiesto,
                'comparacion' => $comparacion,
                'correcta' => $correcta,
            ];
        } catch (Throwable $e) {
            if ($baseCreada) {
                DB::disconnect('restauracion');
                $this->eliminarBase($baseDestino);
            }

            throw $e;
        } finally {
            File::deleteDirectory($temporal);
        }
    }

    private function publicarRadiografias(string $origen, string $destino, int $total): void
    {
        $provisional = $destino.'.tmp-'.bin2hex(random_bytes(8));
        try {
            File::ensureDirectoryExists($provisional);
            if (($total > 0 && ! File::copyDirectory($origen, $provisional)) || ! File::moveDirectory($provisional, $destino)) {
                throw new RuntimeException('No se pudieron copiar todas las radiografías recuperadas.');
            }
        } finally {
            if (is_dir($provisional)) {
                File::deleteDirectory($provisional);
            }
        }
    }

    private function validarDirectorio(string $directorio): string
    {
        $padre = realpath(dirname($directorio));
        if ($padre === false || ! is_dir($padre)) {
            throw new RuntimeException('La carpeta que contendrá las radiografías recuperadas debe existir.');
        }

        $destino = $padre.DIRECTORY_SEPARATOR.basename($directorio);
        $rutaNormalizada = str_replace('\\', '/', $destino);
        foreach ([public_path(), Storage::disk('local')->path('radiografias')] as $protegido) {
            $protegido = rtrim(str_replace('\\', '/', realpath($protegido) ?: $protegido), '/');
            if (strcasecmp($rutaNormalizada, $protegido) === 0 || stripos($rutaNormalizada, $protegido.'/') === 0) {
                throw new RuntimeException('Seleccione un directorio privado separado de las radiografías en uso.');
            }
        }

        if (file_exists($destino) || is_link($destino)) {
            throw new RuntimeException('El directorio de recuperación debe ser nuevo.');
        }

        return $destino;
    }

    public function ultimo(): ?string
    {
        $archivos = glob(config('respaldos.carpeta').DIRECTORY_SEPARATOR.'respaldo-*.enc') ?: [];
        sort($archivos);

        return $archivos === [] ? null : end($archivos);
    }

    public function eliminarBase(string $base): void
    {
        if ($base === $this->conexion()['database']) {
            return;
        }

        DB::statement('DROP DATABASE IF EXISTS "'.str_replace('"', '', $base).'" WITH (FORCE)');
    }

    private function conteos($conexion, array $tablas = self::TABLAS_CONTROL): array
    {
        $conteos = [];
        foreach ($tablas as $tabla) {
            $conteos[$tabla] = (int) $conexion->table($tabla)->count();
        }

        return $conteos;
    }

    private function crearBaseNueva(string $base): void
    {
        $existe = DB::selectOne('SELECT 1 AS existe FROM pg_database WHERE datname = ?', [$base]);
        if ($existe || ! preg_match('/^[a-zA-Z0-9_]{1,63}$/', $base)) {
            throw new RuntimeException('Indique un nombre válido para una base de restauración nueva.');
        }
        DB::statement('CREATE DATABASE "'.$base.'"');
    }

    private function copiarFuera(string $archivo): ?string
    {
        $externo = (string) config('respaldos.destino_externo');
        if ($externo === '') {
            return null;
        }

        $destino = rtrim($externo, '/\\').'/'.basename($archivo);
        if (str_starts_with($destino, 's3://')) {
            $this->copiarS3($archivo, $destino);
        } else {
            if (! is_dir($externo) || realpath($externo) === realpath(dirname($archivo))) {
                throw new RuntimeException('Configure un directorio externo accesible.');
            }
            $temporal = $destino.'.part-'.bin2hex(random_bytes(8));
            try {
                if (! File::copy($archivo, $temporal)
                    || ! hash_equals(hash_file('sha256', $archivo), hash_file('sha256', $temporal))
                    || ! File::move($temporal, $destino)) {
                    throw new RuntimeException('La copia externa no pudo escribirse o verificarse.');
                }
            } finally {
                File::delete($temporal);
            }
        }

        return $destino;
    }

    private function copiarS3(string $origen, string $destino): void
    {
        $argumentos = [config('respaldos.aws_bin'), 's3', 'cp', $origen, $destino, '--checksum-mode', 'ENABLED', '--only-show-errors'];
        if (str_starts_with($destino, 's3://')) {
            array_push($argumentos, '--checksum-algorithm', 'SHA256');
        }
        $proceso = new Process($argumentos);
        $proceso->setTimeout(600)->run();
        if (! $proceso->isSuccessful()) {
            throw new RuntimeException('AWS CLI no pudo completar la copia cifrada en S3.');
        }
    }

    private function rotar(): void
    {
        $archivos = glob(config('respaldos.carpeta').DIRECTORY_SEPARATOR.'respaldo-*.enc') ?: [];
        rsort($archivos);

        foreach (array_slice($archivos, config('respaldos.conservar')) as $antiguo) {
            File::delete($antiguo);
        }
    }

    private function conexion(): array
    {
        return config('database.connections.'.config('database.default'));
    }

    private function ejecutar(string $programa, array $argumentos): void
    {
        $bin = config('respaldos.pg_bin');
        $ejecutable = $bin !== '' ? rtrim($bin, '\\/').DIRECTORY_SEPARATOR.$programa : $programa;
        $conexion = $this->conexion();

        $proceso = new Process(
            array_merge([$ejecutable, '-h', $conexion['host'], '-p', (string) $conexion['port'], '-U', $conexion['username']], $argumentos),
            null,
            ['PGPASSWORD' => (string) $conexion['password']],
        );
        $proceso->setTimeout(600);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            throw new RuntimeException("{$programa} falló: ".trim($proceso->getErrorOutput() ?: $proceso->getOutput()));
        }
    }
}
