<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Tutor;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Consentimiento;
use App\Models\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminGuardianController extends Controller
{
    public function index()
    {
        $guardians = Tutor::whereHas('user', function ($q) {
            $q->where('is_approved', true);
        })->with(['user', 'estudiantes.user', 'consentimientos'])->get();

        // También incluir alumnos ya vinculados por importación que aún requieren
        // registrar/verificar su consentimiento. Sin esto quedarían fuera del formulario.
        $students = Estudiante::with(['user', 'grupo'])
            ->where('is_active', true)
            ->where(function ($q) {
                $q->doesntHave('tutores')
                  ->orWhereDoesntHave('consentimientos', fn ($c) => $c
                      ->where('aceptado', true)->whereNull('fecha_revocado'));
            })->get();

        AuditLog::log('READ', 'tutores', null, 'Consulta de padres/tutores y consentimientos LFPDPPP');

        $groups = Grupo::orderBy('codigo_grupo')->get();

        return view('admin.guardians.index', compact('guardians', 'students', 'groups'));
    }

    public function resetPasswords(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'guardian_ids' => ['required', 'array', 'min:1'],
            'guardian_ids.*' => ['required', 'integer', 'distinct'],
        ], [
            'guardian_ids.required' => 'Seleccione al menos un tutor.',
            'guardian_ids.array' => 'La selección de tutores no es válida.',
            'guardian_ids.min' => 'Seleccione al menos un tutor.',
            'guardian_ids.*.required' => 'La selección contiene un tutor sin identificador.',
            'guardian_ids.*.integer' => 'La selección contiene un identificador de tutor no válido.',
            'guardian_ids.*.distinct' => 'Seleccione cada tutor solo una vez.',
        ]);

        $count = DB::transaction(function () use ($validated) {
            $guardians = Tutor::query()
                ->whereKey($validated['guardian_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $users = User::query()
                ->whereKey($guardians->pluck('user_id')->all())
                ->whereIn('role', ['parent', 'tutor'])
                ->where('is_approved', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($guardians->count() !== count($validated['guardian_ids'])
                || $guardians->contains(fn (Tutor $guardian) => !$users->has($guardian->user_id))) {
                throw ValidationException::withMessages([
                    'guardian_ids' => 'La selección contiene tutores que ya no están disponibles. Revise la lista e intente nuevamente.',
                ]);
            }

            foreach ($users as $user) {
                $user->password = Tutor::DEFAULT_PASSWORD;
                $user->remember_token = null;
                $user->save();

                AuditLog::log('WRITE', 'users', $user->id, 'Contraseña de tutor restablecida desde el listado de tutores.');
            }

            return $users->count();
        }, 3);

        return redirect()->route('admin.guardians.index')
            ->with('success', "Se restableció la contraseña de {$count} cuenta(s) de tutor.");
    }

    public function updateConsentStatus(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'guardian_ids' => ['required', 'array', 'min:1'],
            'guardian_ids.*' => ['required', 'integer', 'distinct'],
            'consent_status' => ['required', 'in:accepted,pending'],
            'consent_confirmed' => ['required_if:consent_status,accepted', 'accepted_if:consent_status,accepted'],
        ], [
            'guardian_ids.*' => 'La selección contiene identificadores de tutor inválidos o repetidos.',
            'guardian_ids.required' => 'Seleccione al menos un tutor.',
            'guardian_ids.array' => 'La selección de tutores no es válida.',
            'guardian_ids.min' => 'Seleccione al menos un tutor.',
            'consent_status.required' => 'Seleccione el estado del consentimiento.',
            'consent_status.in' => 'Seleccione un estado de consentimiento válido.',
            'consent_confirmed.required_if' => 'Confirme que los tutores otorgaron su consentimiento.',
            'consent_confirmed.accepted_if' => 'Confirme que los tutores otorgaron su consentimiento.',
        ]);

        $accepted = $validated['consent_status'] === 'accepted';
        [$changed, $withoutStudents] = DB::transaction(function () use ($validated, $accepted, $request) {
            $guardians = Tutor::query()
                ->whereKey($validated['guardian_ids'])
                ->whereHas('user', fn ($query) => $query->where('is_approved', true)->whereIn('role', ['parent', 'tutor']))
                ->with(['estudiantes.user'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($guardians->count() !== count($validated['guardian_ids'])) {
                throw ValidationException::withMessages([
                    'guardian_ids' => 'La selección contiene tutores que ya no están disponibles.',
                ]);
            }

            $changed = 0;
            $withoutStudents = 0;
            foreach ($guardians as $guardian) {
                if ($guardian->estudiantes->isEmpty()) {
                    $withoutStudents++;
                    continue;
                }

                $active = $guardian->consentimientos()
                    ->whereIn('estudiante_id', $guardian->estudiantes->modelKeys())
                    ->where('aceptado', true)->whereNull('fecha_revocado');

                if ($accepted) {
                    $covered = $active->pluck('estudiante_id')->flip();
                    foreach ($guardian->estudiantes as $student) {
                        if (!$covered->has($student->id)) {
                            $this->registerConsent($guardian, $student, $request);
                            $changed++;
                        }
                    }
                } else {
                    foreach ($active->get() as $consent) {
                        $consent->update(['fecha_revocado' => now()]);
                        AuditLog::log('WRITE', 'consentimientos', $consent->id, 'Consentimiento marcado como pendiente desde el listado de tutores.');
                        $changed++;
                    }
                }
            }

            return [$changed, $withoutStudents];
        }, 3);

        $message = $changed > 0
            ? "Consentimientos actualizados: {$changed}."
            : 'Los consentimientos seleccionados ya estaban en el estado solicitado o no había alumnos vinculados.';
        if ($withoutStudents > 0) {
            $message .= " Tutores omitidos por no tener alumnos vinculados: {$withoutStudents}.";
        }

        return redirect()->route('admin.guardians.index')->with('success', $message);
    }

    public function storeGuardian(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|digits:10',
            'relationship' => 'required|in:padre,madre,tutor_legal',
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', function (string $attribute, string $value, \Closure $fail) {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('La contraseña contiene caracteres no admitidos o supera el tamaño permitido.');
                }
            }],
            'students' => 'required|array|min:1',
            'students.*' => 'required|array',
            'students.*.nombre' => 'required|string|max:100',
            'students.*.apellido_paterno' => 'required|string|max:100',
            'students.*.apellido_materno' => 'nullable|string|max:100',
            'students.*.birth_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'students.*.group_id' => ['required', 'integer', Rule::exists('grupos', 'id')->whereNull('deleted_at')],
            'students.*.matricula' => ['nullable', 'string', 'max:50', 'distinct:ignore_case', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', Rule::unique('estudiantes', 'matricula')],
            'consent_accepted' => 'required|accepted',
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'max.string' => 'El campo :attribute no puede superar :max caracteres.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.unique' => 'El correo electrónico ya pertenece a otro usuario.',
            'phone.digits' => 'El teléfono debe contener 10 dígitos.',
            'relationship.in' => 'Seleccione un parentesco válido.',
            'password.min' => 'La contraseña debe contener al menos :min caracteres.',
            'students.required' => 'Agregue al menos un alumno.',
            'students.array' => 'Ingrese los datos de los alumnos.',
            'students.min' => 'Agregue al menos un alumno.',
            'students.*.required' => 'Complete los datos del alumno.',
            'students.*.array' => 'Ingrese los datos del alumno.',
            'students.*.matricula.distinct' => 'Cada alumno debe tener una matrícula diferente.',
            'students.*.birth_date.date_format' => 'Ingrese una fecha de nacimiento válida.',
            'students.*.birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'students.*.group_id.required' => 'Seleccione el grupo del alumno.',
            'students.*.group_id.integer' => 'Seleccione un grupo válido.',
            'students.*.group_id.exists' => 'El grupo seleccionado ya no está disponible.',
            'students.*.matricula.regex' => 'La matrícula debe empezar con una letra o un número y solo puede contener letras, números, puntos, diagonales, guiones y guiones bajos.',
            'students.*.matricula.unique' => 'La matrícula ya está registrada, incluso si el alumno fue dado de baja.',
            'consent_accepted.required' => 'Confirme que el tutor otorgó su consentimiento.',
            'consent_accepted.accepted' => 'Confirme que el tutor otorgó su consentimiento.',
        ], [
            'nombre' => 'nombre del tutor',
            'apellido_paterno' => 'apellido paterno del tutor',
            'apellido_materno' => 'apellido materno del tutor',
            'email' => 'correo electrónico',
            'phone' => 'teléfono',
            'relationship' => 'parentesco',
            'password' => 'contraseña',
            'students.*.nombre' => 'nombre del alumno',
            'students.*.apellido_paterno' => 'apellido paterno del alumno',
            'students.*.apellido_materno' => 'apellido materno del alumno',
            'students.*.matricula' => 'matrícula',
        ]);

        $password = Hash::make($validated['password']);
        $students = collect($validated['students']);
        $groupIds = $students->pluck('group_id')->unique()->sort()->values();
        $reservedAccounts = $students->pluck('matricula')->filter()->map(fn ($account) => strtoupper($account))->all();
        for ($attempt = 1; ; $attempt++) {
            $matricula = null;
            $index = null;
            try {
                $accounts = DB::transaction(function () use ($validated, $request, $password, $students, $groupIds, $reservedAccounts, &$matricula, &$index) {
                    $groups = Grupo::query()->whereIn('id', $groupIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    foreach ($students as $studentIndex => $data) {
                        if (!$groups->has($data['group_id'])) {
                            throw ValidationException::withMessages(["students.{$studentIndex}.group_id" => 'El grupo seleccionado ya no está disponible.']);
                        }
                    }

                    $user = User::create([
                        'nombre' => $validated['nombre'],
                        'apellido_paterno' => $validated['apellido_paterno'],
                        'apellido_materno' => $validated['apellido_materno'] ?? null,
                        'email' => $validated['email'],
                        'phone' => $validated['phone'] ?? null,
                        'password' => $password,
                        'role' => 'parent',
                        'is_approved' => true,
                    ]);
                    $guardian = Tutor::create([
                        'user_id' => $user->id,
                        'parentesco' => $validated['relationship'],
                        'telefono' => $validated['phone'] ?? null,
                        'correo_notificaciones' => $user->email,
                        'alertas_correo_activadas' => true,
                    ]);
                    AuditLog::log('WRITE', 'tutores', $guardian->id, "Tutor registrado: {$user->nombre_completo}");
                    $accounts = [];

                    foreach ($students as $index => $data) {
                        $group = $groups->get($data['group_id']);
                        $matricula = $data['matricula'] ?? null;
                        if ($matricula === null) {
                            $sequence = Estudiante::nextMatriculaSequence($group);
                            do {
                                $matricula = Estudiante::formatMatricula($group, $sequence++);
                            } while (in_array(strtoupper($matricula), $reservedAccounts, true));
                        }
                        $studentUser = User::create([
                            'nombre' => $data['nombre'],
                            'apellido_paterno' => $data['apellido_paterno'],
                            'apellido_materno' => $data['apellido_materno'] ?? null,
                            'role' => 'student',
                            'is_approved' => true,
                        ]);
                        $student = Estudiante::create([
                            'user_id' => $studentUser->id,
                            'matricula' => $matricula,
                            'fecha_nacimiento' => $data['birth_date'] ?? null,
                            'grupo_id' => $group->id,
                        ]);

                        $this->registerConsent($guardian, $student, $request);
                        AuditLog::log('WRITE', 'estudiantes', $student->id, "Estudiante registrado: {$studentUser->nombre_completo} ({$student->matricula})");
                        $accounts[] = $student->matricula;
                    }

                    return $accounts;
                });
                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (User::withTrashed()->where('email', $validated['email'])->exists()) {
                    throw ValidationException::withMessages(['email' => 'El correo electrónico ya pertenece a otro usuario.']);
                }
                if ($matricula === null || !Estudiante::withTrashed()->where('matricula', $matricula)->exists()) {
                    throw $exception;
                }
                if (isset($validated['students'][$index]['matricula']) || $attempt >= 3) {
                    throw ValidationException::withMessages(["students.{$index}.matricula" => 'La matrícula ya está registrada. Revise el dato e intente nuevamente.']);
                }
            }
        }

        $message = count($accounts) === 1
            ? "Tutor y alumno registrados y vinculados correctamente. Matrícula del alumno: {$accounts[0]}."
            : 'Tutor registrado y '.count($accounts).' alumnos vinculados correctamente.';

        return redirect()->route('admin.guardians.index')->with('success', $message);
    }

    public function updateGuardian(Request $request, Tutor $guardian)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'email' => 'required|email|unique:users,email,' . $guardian->user_id,
            'phone' => 'nullable|string|digits:10',
            'relationship' => 'required|in:padre,madre,tutor_legal',
            'password' => 'nullable|string|min:8',
        ], [
            'nombre.required' => 'El nombre del padre o tutor es obligatorio.',
            'apellido_paterno.required' => 'El apellido paterno es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingrese una dirección de correo válida.',
            'email.unique' => 'El correo electrónico ya pertenece a otro usuario.',
            'relationship.required' => 'Debe seleccionar el parentesco.',
            'password.min' => 'La contraseña debe contener al menos 8 caracteres.',
            'phone.digits' => 'El número de teléfono debe contener 10 dígitos.',
        ]);

        DB::transaction(function () use ($guardian, $validated) {
            $userData = [
                'nombre' => $validated['nombre'],
                'apellido_paterno' => $validated['apellido_paterno'],
                'apellido_materno' => $validated['apellido_materno'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone'],
            ];

            if (!empty($validated['password'])) {
                $userData['password'] = Hash::make($validated['password']);
            }

            $guardian->user->update($userData);

            $guardian->update([
                'parentesco' => $validated['relationship'],
                'telefono' => $validated['phone'],
                'correo_notificaciones' => $validated['email'],
            ]);
        });

        AuditLog::log('WRITE', 'tutores', $guardian->id, "Tutor/Padre actualizado: {$guardian->user->nombre_completo}");

        return redirect()->route('admin.guardians.index')->with('success', "Datos del Padre/Tutor actualizados correctamente.");
    }

    public function destroyGuardian(Tutor $guardian)
    {
        $name = $guardian->user->nombre_completo;
        $user = $guardian->user;
        $guardian->delete();
        if ($user) {
            $user->delete();
        }

        AuditLog::log('WRITE', 'tutores', null, "Tutor eliminado (Soft Delete): {$name}");

        return redirect()->route('admin.guardians.index')->with('success', "Padre/Tutor {$name} eliminado del sistema.");
    }

    public function linkStudent(Request $request)
    {
        $validated = $request->validate([
            'guardian_id' => 'required|exists:tutores,id',
            'student_id' => 'required|exists:estudiantes,id',
            'consent_accepted' => 'required|accepted',
        ], [
            'guardian_id.required' => 'Debe seleccionar un padre o tutor.',
            'student_id.required' => 'Debe seleccionar un estudiante.',
            'consent_accepted.required' => 'Debe marcar la aceptación del aviso de privacidad LFPDPPP.',
            'consent_accepted.accepted' => 'Es obligatorio aceptar el consentimiento LFPDPPP para registrar la vinculación.',
        ]);

        $guardian = Tutor::findOrFail($validated['guardian_id']);
        $student = Estudiante::findOrFail($validated['student_id']);

        // Enforce strict 1-tutor-per-student rule: check if student is already assigned to another guardian
        if ($student->tutores()->where('tutores.id', '!=', $guardian->id)->exists()) {
            return back()->withInput()->withErrors([
                'student_id' => "El estudiante {$student->nombre_completo} ya tiene un tutor vinculado y solo se permite 1 tutor por estudiante."
            ]);
        }

        DB::transaction(fn () => $this->registerConsent($guardian, $student, $request));

        return redirect()->route('admin.guardians.index')->with('success', 'Vinculación y consentimiento registrados correctamente.');
    }

    private function registerConsent(Tutor $guardian, Estudiante $student, Request $request): void
    {
        $fecha = now();
        $guardian->estudiantes()->syncWithoutDetaching([$student->id => ['fecha_verificacion' => $fecha]]);

        $consent = Consentimiento::create([
            'tutor_id' => $guardian->id,
            'estudiante_id' => $student->id,
            'version_consentimiento' => 'v1.0-LFPDPPP',
            'aceptado' => true,
            'ip_address' => $request->ip(),
            'fecha_otorgado' => $fecha,
        ]);

        AuditLog::log('WRITE', 'consentimientos', $consent->id, "Consentimiento LFPDPPP registrado para el tutor {$guardian->id} y el estudiante {$student->nombre_completo}");
    }

    public function unlinkStudent(Tutor $guardian, Estudiante $student)
    {
        $guardian->estudiantes()->detach($student->id);

        AuditLog::log('WRITE', 'tutores', $guardian->id, "Estudiante {$student->nombre_completo} desvinculado del tutor {$guardian->user->nombre_completo}");

        return redirect()->route('admin.guardians.index')->with('success', "Estudiante {$student->nombre_completo} desvinculado del tutor correctamente.");
    }
}
