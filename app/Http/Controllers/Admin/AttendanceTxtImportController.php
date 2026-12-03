<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\AuditLog;
use App\Models\Estudiante;
use App\Models\Grupo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceTxtImportController extends Controller
{
    public function index()
    {
        return view('admin.attendance.import-txt', [
            'today' => now('America/Mexico_City')->toDateString(),
            'groups' => Grupo::orderBy('codigo_grupo')->get(),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'grupo_id' => ['required', 'integer', Rule::exists('grupos', 'id')->whereNull('deleted_at')],
        ], [
            'grupo_id.required' => 'Seleccione un grupo.',
            'grupo_id.integer' => 'Seleccione un grupo válido.',
            'grupo_id.exists' => 'El grupo seleccionado ya no está disponible.',
        ]);

        $group = Grupo::findOrFail($validated['grupo_id']);
        $codes = $group->estudiantes()->where('is_active', true)->orderBy('matricula')->pluck('uuid');
        if ($codes->isEmpty()) {
            throw ValidationException::withMessages(['grupo_id' => 'El grupo seleccionado no tiene alumnos activos.']);
        }

        AuditLog::log('READ', 'grupos', $group->id, 'Descarga TXT de '.$codes->count().' códigos de credencial del grupo.');

        return response()->streamDownload(
            function () use ($codes) {
                echo $codes->implode("\n")."\n";
            },
            'credenciales-grupo-'.Estudiante::matriculaGroupToken($group).'.txt',
            ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store, private'],
        );
    }

    public function store(Request $request)
    {
        $today = now('America/Mexico_City')->toDateString();
        $validated = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'archivo' => ['required', 'file', 'extensions:txt', 'max:512'],
        ], [
            'fecha.required' => 'Seleccione la fecha de asistencia.',
            'fecha.date_format' => 'Ingrese una fecha válida.',
            'fecha.before_or_equal' => 'La fecha de asistencia no puede ser futura.',
            'archivo.required' => 'Seleccione un archivo TXT.',
            'archivo.file' => 'No se pudo recibir el archivo.',
            'archivo.extensions' => 'El archivo debe tener la extensión .txt.',
            'archivo.max' => 'El archivo no puede superar los 512 KB.',
        ]);

        $content = $validated['archivo']->get();
        $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;
        $lines = preg_split('/\r\n|\n|\r/', $content);
        if (count($lines) > 10000) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no puede superar las 10 000 líneas.']);
        }

        $codes = [];
        $invalidLines = [];
        $duplicates = 0;
        foreach ($lines as $index => $line) {
            $code = strtolower(trim($line));
            if ($code === '') {
                continue;
            }
            if (!preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $code)) {
                $invalidLines[] = $index + 1;
            } elseif (isset($codes[$code])) {
                $duplicates++;
            } else {
                $codes[$code] = $index + 1;
            }
        }

        if ($invalidLines !== [] || $codes === []) {
            $message = $invalidLines === []
                ? 'El archivo no contiene códigos de credencial.'
                : 'El archivo debe contener un UUID por línea. Revise las líneas '.implode(', ', array_slice($invalidLines, 0, 20)).'.';
            throw ValidationException::withMessages(['archivo' => $message]);
        }

        $date = $validated['fecha'];
        $result = DB::transaction(function () use ($date, $codes, $duplicates) {
            $students = collect(array_chunk(array_keys($codes), 500))
                ->flatMap(fn ($chunk) => Estudiante::whereIn('uuid', $chunk)->where('is_active', true)->pluck('id'))
                ->sort()->values();
            $result = ['date' => $date, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'duplicates' => $duplicates];
            $unmatched = $codes;

            foreach ($students->chunk(500) as $ids) {
                $active = Estudiante::whereIntegerInRaw('id', $ids->all())->where('is_active', true)
                    ->orderBy('id')->lockForUpdate()->get(['id', 'uuid']);
                $attendances = Asistencia::whereIntegerInRaw('estudiante_id', $active->modelKeys())
                    ->whereDate('fecha', $date)->orderBy('id')->lockForUpdate()->get()->keyBy('estudiante_id');

                foreach ($active as $student) {
                    unset($unmatched[strtolower($student->uuid)]);
                    $attendance = $attendances->get($student->id);
                    if ($attendance === null) {
                        Asistencia::create([
                            'estudiante_id' => $student->id,
                            'fecha' => $date,
                            'estado' => 'presente',
                            'metodo_escaneo' => 'manual_admin',
                        ]);
                        $result['created']++;
                    } elseif (in_array($attendance->estado, ['falta', 'justificado'], true)) {
                        $attendance->update(['estado' => 'presente']);
                        $result['updated']++;
                    } else {
                        $result['unchanged']++;
                    }
                }
            }

            $result['unmatched'] = count($unmatched);
            $result['unmatchedLines'] = array_slice(array_values($unmatched), 0, 20);
            AuditLog::log('WRITE', 'asistencias', null, "Importación TXT del {$date}: {$result['created']} altas, {$result['updated']} cambios y {$result['unmatched']} códigos sin alumno activo.");

            return $result;
        }, 3);

        return redirect()->route('admin.attendance.txt.index')->with('attendanceTxtResult', $result);
    }
}
