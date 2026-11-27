<fieldset class="border rounded p-3 mb-3" data-student-row="{{ $index }}">
    <legend class="float-none w-auto px-2 fs-6 fw-semibold mb-0">Alumno <span data-student-number>{{ $number }}</span></legend>
    <div class="d-flex justify-content-end">
        <button type="button" class="btn btn-sm btn-link text-danger p-0 mb-2" data-remove-student hidden>
            <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Quitar alumno
        </button>
    </div>

    @if($feedback->has("students.$index"))
        <p class="text-danger small">{{ $feedback->first("students.$index") }}</p>
    @endif

    <div class="row g-3">
        @foreach([
            'nombre' => ['Nombre(s)', true],
            'apellido_paterno' => ['Apellido paterno', true],
            'apellido_materno' => ['Apellido materno (opcional)', false],
        ] as $field => [$label, $required])
            @php($error = $feedback->first("students.$index.$field"))
            <div class="col-md-4">
                <label for="alumno-{{ $index }}-{{ $field }}" class="form-label">{{ $label }}</label>
                <input id="alumno-{{ $index }}-{{ $field }}" name="students[{{ $index }}][{{ $field }}]"
                    class="form-control {{ $error ? 'is-invalid' : '' }}" value="{{ is_scalar($data[$field] ?? null) ? $data[$field] : '' }}"
                    maxlength="100" @required($required) aria-describedby="alumno-{{ $index }}-{{ $field }}-error">
                <div id="alumno-{{ $index }}-{{ $field }}-error" class="invalid-feedback">{{ $error ?: 'Ingrese este dato.' }}</div>
            </div>
        @endforeach

        @php($groupError = $feedback->first("students.$index.group_id"))
        <div class="col-md-4">
            <label for="alumno-{{ $index }}-grupo" class="form-label">Grupo</label>
            <select id="alumno-{{ $index }}-grupo" name="students[{{ $index }}][group_id]" class="form-select {{ $groupError ? 'is-invalid' : '' }}"
                required aria-describedby="alumno-{{ $index }}-grupo-error">
                <option value="">{{ $groups->isEmpty() ? 'No hay grupos disponibles' : 'Seleccione el grupo' }}</option>
                @foreach($groups as $group)
                    <option value="{{ $group->id }}" @selected(($data['group_id'] ?? null) == $group->id)>
                        {{ $group->nombre_visible }} · {{ ucfirst($group->turno) }} · {{ $group->ciclo_escolar }}
                    </option>
                @endforeach
            </select>
            <div id="alumno-{{ $index }}-grupo-error" class="invalid-feedback">{{ $groupError ?: 'Seleccione el grupo del alumno.' }}</div>
        </div>

        @php($birthError = $feedback->first("students.$index.birth_date"))
        <div class="col-md-4">
            <label for="alumno-{{ $index }}-fecha" class="form-label">Fecha de nacimiento (opcional)</label>
            <input id="alumno-{{ $index }}-fecha" name="students[{{ $index }}][birth_date]" type="date"
                class="form-control {{ $birthError ? 'is-invalid' : '' }}" max="{{ now()->toDateString() }}"
                value="{{ is_scalar($data['birth_date'] ?? null) ? $data['birth_date'] : '' }}" aria-describedby="alumno-{{ $index }}-fecha-error">
            <div id="alumno-{{ $index }}-fecha-error" class="invalid-feedback">{{ $birthError ?: 'Ingrese una fecha válida que no sea futura.' }}</div>
        </div>

        @php($accountError = $feedback->first("students.$index.matricula"))
        <div class="col-md-4">
            <label for="alumno-{{ $index }}-matricula" class="form-label">Matrícula (opcional)</label>
            <input id="alumno-{{ $index }}-matricula" name="students[{{ $index }}][matricula]"
                class="form-control {{ $accountError ? 'is-invalid' : '' }}" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9._\/\-]*"
                value="{{ is_scalar($data['matricula'] ?? null) ? $data['matricula'] : '' }}"
                aria-describedby="alumno-{{ $index }}-matricula-help alumno-{{ $index }}-matricula-error">
            <div id="alumno-{{ $index }}-matricula-help" class="form-text">Si la deja vacía, se genera automáticamente.</div>
            <div id="alumno-{{ $index }}-matricula-error" class="invalid-feedback">{{ $accountError ?: 'Empiece con una letra o un número y use solo letras, números, puntos, diagonales, guiones o guiones bajos.' }}</div>
        </div>
    </div>
</fieldset>
