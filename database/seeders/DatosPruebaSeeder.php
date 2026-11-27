<?php

namespace Database\Seeders;

use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class DatosPruebaSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->cargarRoles();
            $materias = $this->cargarMaterias();

            foreach ($this->familias() as $i => [$nombre, $paterno, $materno, $nombreTutor, $apellidoTutor, $parentesco, $docente]) {
                $grado = 1 + $i % 3;
                $turno = $i < 10 ? 'matutino' : 'vespertino';
                $codigo = sprintf('G-%d-%d', $grado, 81 + intdiv($i, 3));
                $grupo = Grupo::withTrashed()->firstOrCreate(['codigo_grupo' => $codigo], [
                    'nombre_grupo' => Grupo::generarNombreAcademico($codigo, (string) $grado),
                    'grado' => $grado,
                    'turno' => $turno,
                    'ciclo_escolar' => '2026-2027',
                ]);

                $alumno = $this->usuario('student', [$nombre, $paterno, $materno]);
                $estudiante = Estudiante::withTrashed()->firstOrCreate(['user_id' => $alumno->id], [
                    'matricula' => Estudiante::generateNextMatricula($grupo, 2026),
                    'fecha_nacimiento' => Carbon::create(2011 - $grado, 1 + $i % 12, 5 + $i)->toDateString(),
                    'grupo_id' => $grupo->id,
                    'is_active' => true,
                ]);

                $tutor = $this->usuario('parent', $parentesco === 'padre'
                    ? [$nombreTutor, $paterno, $apellidoTutor]
                    : [$nombreTutor, $materno, $apellidoTutor]);
                $perfil = Tutor::withTrashed()->firstOrCreate(['user_id' => $tutor->id], [
                    'parentesco' => $parentesco,
                    'correo_notificaciones' => $tutor->email,
                    'alertas_correo_activadas' => false,
                    'alertas_whatsapp_activadas' => false,
                ]);
                $profesor = $this->usuario('teacher', explode('|', $docente));
                $this->cargarActividad($i, $grupo, $estudiante, $perfil, $profesor, $materias[$grado][$i % 7]);
                $this->cargarInfraestructura($estudiante, $tutor);
            }

            $this->cargarColas();
        });

        $conexion = DB::connection();
        foreach ($conexion->getSchemaBuilder()->getTableListing($conexion->getDatabaseName(), false) as $tabla) {
            $this->command?->line(sprintf('%s: %d', $tabla, DB::table($tabla)->count()));
        }
    }

    private function usuario(string $rol, array $nombre): User
    {
        $email = Str::slug(implode(' ', $nombre), '.').'@bachillerato.example';
        return User::withTrashed()->firstOrCreate(['email' => $email], [
            'nombre' => $nombre[0],
            'apellido_paterno' => $nombre[1],
            'apellido_materno' => $nombre[2],
            'role' => $rol,
            'is_approved' => true,
        ]);
    }

    private function cargarMaterias(): array
    {
        $programa = [
            1 => ['Pensamiento matemático I', 'Lengua y comunicación I', 'Inglés I', 'Cultura digital I', 'La materia y sus interacciones', 'Ciencias sociales I', 'Humanidades I'],
            2 => ['Pensamiento matemático III', 'Lengua y comunicación III', 'Inglés III', 'Cultura digital III', 'Ecosistemas y biodiversidad', 'Conciencia histórica I', 'Humanidades III'],
            3 => ['Cálculo diferencial', 'Literatura mexicana', 'Inglés V', 'Programación aplicada', 'Física experimental', 'Derecho y ciudadanía', 'Probabilidad y estadística'],
        ];
        $claves = ['MAT', 'LEN', 'ING', 'DIG', 'CN', 'SOC', 'HUM'];
        $materias = [];

        foreach ($programa as $grado => $nombres) {
            $semestre = $grado * 2 - 1;
            foreach ($nombres as $i => $nombre) {
                $materias[$grado][] = Materia::withTrashed()->firstOrCreate(
                    ['clave' => "{$claves[$i]}-BG{$semestre}"],
                    ['nombre' => $nombre, 'semestre' => $semestre],
                );
            }
        }

        return $materias;
    }

    private function cargarActividad(int $i, Grupo $grupo, Estudiante $estudiante, Tutor $tutor, User $profesor, Materia $materia): void
    {
        $dias = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];
        $dia = $i % 5;
        $fecha = Carbon::create(2026, 11, 9)->addDays($dia)->toDateString();
        $verificacion = '2026-09-01 10:00:00';
        $matutino = $grupo->turno === 'matutino';
        $inicio = $matutino ? '07:00:00' : '14:00:00';
        $fin = $matutino ? '08:40:00' : '15:40:00';

        DB::table('estudiante_tutor')->insertOrIgnore([
            'estudiante_id' => $estudiante->id,
            'tutor_id' => $tutor->id,
            'fecha_verificacion' => $verificacion,
            'created_at' => $verificacion,
            'updated_at' => $verificacion,
        ]);
        $consentimiento = [
            'tutor_id' => $tutor->id,
            'estudiante_id' => $estudiante->id,
            'version_consentimiento' => 'v1.0-LFPDPPP',
        ];
        $this->insertar('consentimientos', $consentimiento, [
            'aceptado' => true,
            'fecha_otorgado' => $verificacion,
            'created_at' => $verificacion,
            'updated_at' => $verificacion,
        ]);
        $this->insertar('docente_grupo', [
            'docente_id' => $profesor->id,
            'grupo_id' => $grupo->id,
            'materia_id' => $materia->id,
            'dia_semana' => $dias[$dia],
        ], [
            'hora_inicio' => $inicio,
            'hora_fin' => $fin,
            'aula' => 'Aula '.(201 + $i),
            'created_at' => $verificacion,
            'updated_at' => $verificacion,
        ]);
        $this->insertar('audit_logs', [
            'user_id' => $tutor->user_id,
            'action' => 'WRITE',
            'target_table' => 'consentimientos',
            'target_id' => DB::table('consentimientos')->where($consentimiento)->value('id'),
            'details' => 'Datos de prueba: el tutor autorizó el registro de asistencia.',
        ], ['created_at' => $verificacion, 'ip_address' => '192.0.2.'.($i + 1)]);

        $salida = $matutino ? '13:10:00' : '20:10:00';
        $estado = match ($i % 10) {
            3 => 'retardo',
            6 => 'falta',
            9 => 'justificado',
            default => 'presente',
        };
        $entrada = match ($estado) {
            'presente' => $matutino ? '06:54:00' : '13:54:00',
            'retardo' => $matutino ? '07:18:00' : '14:18:00',
            default => null,
        };
        $this->insertar('asistencias', ['estudiante_id' => $estudiante->id, 'fecha' => $fecha], [
            'estado' => $estado,
            'hora_entrada' => $entrada,
            'hora_salida' => $entrada === null ? null : $salida,
            'metodo_escaneo' => $entrada === null ? 'manual_admin' : 'qr_usb',
            'observaciones' => $estado === 'justificado' ? 'Justificante recibido en control escolar.' : null,
            'created_at' => $fecha.' '.$inicio,
            'updated_at' => $fecha.' '.$salida,
        ]);
        $this->insertar('asistencias_docentes', ['docente_id' => $profesor->id, 'fecha' => $fecha], [
            'estado' => 'presente',
            'hora_entrada' => $matutino ? '06:45:00' : '13:45:00',
            'hora_salida' => $fin,
            'metodo_escaneo' => 'qr_camera',
            'created_at' => $fecha.' '.$inicio,
            'updated_at' => $fecha.' '.$fin,
        ]);
    }

    private function insertar(string $tabla, array $identidad, array $datos): void
    {
        if (!DB::table($tabla)->where($identidad)->exists()) {
            DB::table($tabla)->insert($identidad + $datos);
        }
    }

    private function cargarRoles(): void
    {
        $roles = [
            'consulta-grupos-demo' => ['Consulta de grupos (pruebas)', ['groups.view']],
            'consulta-escolar-demo' => ['Consulta de expedientes (pruebas)', ['students.view', 'groups.view']],
            'reportes-demo' => ['Reportes de asistencia (pruebas)', ['attendance.students.view', 'attendance.export']],
        ];

        foreach ($roles as $slug => [$nombre, $codigos]) {
            $this->insertar('access_roles', ['slug' => $slug], [
                'name' => $nombre,
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $rol = DB::table('access_roles')->where('slug', $slug)->value('id');
            foreach (DB::table('access_permissions')->whereIn('code', $codigos)->pluck('id') as $permiso) {
                DB::table('access_permission_role')->insertOrIgnore(['role_id' => $rol, 'permission_id' => $permiso]);
            }
        }
    }

    private function cargarInfraestructura(Estudiante $estudiante, User $tutor): void
    {
        $clave = 'escuela_demo:asistencia:'.$estudiante->matricula;
        $vencido = now()->subDays(30);

        $this->insertar('cache', ['key' => $clave], [
            'value' => serialize(['matricula' => $estudiante->matricula, 'grupo_id' => $estudiante->grupo_id]),
            'expiration' => $vencido->timestamp,
        ]);
        $this->insertar('cache_locks', ['key' => $clave], [
            'owner' => Str::random(32),
            'expiration' => $vencido->timestamp,
        ]);
        if (!DB::table('password_reset_tokens')->where('email', $tutor->email)->exists()) {
            DB::table('password_reset_tokens')->insert([
                'email' => $tutor->email,
                'token' => Hash::make(Str::random(64)),
                'created_at' => $vencido,
            ]);
        }
        $this->insertar('sessions', ['id' => substr(hash('sha256', $clave), 0, 40)], [
            'ip_address' => '192.0.2.90',
            'payload' => base64_encode(serialize(['_previous' => ['url' => '/login']])),
            'last_activity' => $vencido->timestamp,
        ]);
    }

    private function cargarColas(): void
    {
        $cola = 'escuela-demo';
        $conexion = new DatabaseQueue(DB::connection(), 'jobs', $cola);
        $conexion->setContainer(app());
        $conexion->setConnectionName('database');
        $realizados = now()->subDays(2);

        for ($i = 0; $i < 20; $i++) {
            $id = 'escuela-demo-asistencia-'.sprintf('%02d', $i + 1);
            $trabajo = DB::table('jobs')->where('queue', $cola)->where('payload', 'like', '%'.$id.'%')->first();
            if ($trabajo === null) {
                $jobId = $conexion->push(static function () use ($id) {
                    // Trabajo de diagnóstico local sin efectos externos.
                }, '', $cola);
                $trabajo = DB::table('jobs')->find($jobId);
            }

            $payload = json_decode($trabajo->payload, true, flags: JSON_THROW_ON_ERROR);
            $uuidFallido = Uuid::uuid5(Uuid::NAMESPACE_URL, 'https://bachillerato.example/colas/'.$id)->toString();
            $payload['uuid'] = $uuidFallido;
            $payload['fixture'] = $id;
            $this->insertar('failed_jobs', ['uuid' => $uuidFallido], [
                'connection' => 'database',
                'queue' => $cola,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'exception' => 'RuntimeException: El archivo de entrada del reporte simulado no estaba disponible.',
                'failed_at' => $realizados,
            ]);
            $this->insertar('job_batches', ['id' => $id], [
                'name' => 'Validación de reporte de asistencia · '.($realizados->copy()->subDays($i)->toDateString()),
                'total_jobs' => 1,
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => serialize([]),
                'created_at' => $realizados->timestamp - 30,
                'finished_at' => $realizados->timestamp,
            ]);
        }
    }

    private function familias(): array
    {
        return [
            ['Mariana', 'Salazar', 'Vega', 'Javier', 'Mendoza', 'padre', 'Beatriz|Granados|Mora'],
            ['Emiliano', 'Ríos', 'Castañeda', 'Adriana', 'Soto', 'madre', 'Raúl|Montoya|León'],
            ['Ximena', 'Aguilar', 'Navarro', 'Fernando', 'Mejía', 'padre', 'Elisa|Delgado|Ponce'],
            ['Santiago', 'Romero', 'Silva', 'Rocío', 'Durán', 'madre', 'Arturo|Zamora|Solís'],
            ['Valeria', 'Cervantes', 'Fuentes', 'Alejandro', 'Ibarra', 'padre', 'Mónica|Palacios|Serna'],
            ['Nicolás', 'Paredes', 'Lozano', 'Martha', 'Luna', 'madre', 'Gerardo|Campos|Barrera'],
            ['Renata', 'Escobar', 'Molina', 'Héctor', 'Galván', 'padre', 'Cecilia|Guevara|Paz'],
            ['Julián', 'Ortiz', 'Acosta', 'Claudia', 'Núñez', 'madre', 'Alonso|Valdés|Rangel'],
            ['Lucía', 'Bautista', 'Sandoval', 'Rubén', 'Robles', 'padre', 'Patricia|Márquez|Segura'],
            ['Leonardo', 'Vargas', 'Cortés', 'Gabriela', 'Beltrán', 'madre', 'Óscar|Uribe|Cuevas'],
            ['Natalia', 'Montalvo', 'Rojas', 'Ignacio', 'Miranda', 'padre', 'Lorena|Treviño|Sosa'],
            ['Andrés', 'Silva', 'Medina', 'Verónica', 'Estrada', 'madre', 'Felipe|Rosales|Sierra'],
            ['Regina', 'Guzmán', 'Peña', 'Rafael', 'Olivares', 'padre', 'Graciela|Macías|Reyes'],
            ['Sebastián', 'Aguirre', 'Serrano', 'Isabel', 'Arias', 'madre', 'Ernesto|Salgado|Corona'],
            ['Daniela', 'Orozco', 'Reyna', 'Mauricio', 'Suárez', 'padre', 'Inés|Figueroa|Cano'],
            ['Gael', 'Carrillo', 'Mercado', 'Alejandra', 'Santos', 'madre', 'Víctor|Maldonado|Rocha'],
            ['Paula', 'Espinosa', 'Montes', 'Sergio', 'Padilla', 'padre', 'Nora|Valencia|Osorio'],
            ['Bruno', 'Valdez', 'Pineda', 'Diana', 'Varela', 'madre', 'Luis|Pacheco|Cárdenas'],
            ['Clara', 'Meza', 'Ponce', 'Eduardo', 'Cisneros', 'padre', 'Ana|Ferrer|Carrasco'],
            ['Iván', 'Duarte', 'Rivas', 'Teresa', 'Neri', 'madre', 'Jorge|Bravo|Villaseñor'],
        ];
    }
}
