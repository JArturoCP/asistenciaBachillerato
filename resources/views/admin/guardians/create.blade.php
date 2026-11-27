@php
    $feedback = old('form_modal_id') === 'modalCreateGuardian' ? $errors->getBag('default') : new \Illuminate\Support\MessageBag();
    $tutorFields = [
        ['nombre', 'Nombre(s)', true],
        ['apellido_paterno', 'Apellido paterno', true],
        ['apellido_materno', 'Apellido materno', false],
    ];
    $previousStudents = old('form_modal_id') === 'modalCreateGuardian' ? old('students') : null;
    $studentRows = is_array($previousStudents) && $previousStudents ? $previousStudents : [[]];
@endphp

<div class="modal fade" id="modalCreateGuardian" tabindex="-1" aria-labelledby="createGuardianTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="createGuardianForm" class="modal-content card-custom" action="{{ route('admin.guardians.store') }}" method="POST">
            @csrf
            <input type="hidden" name="form_modal_id" value="modalCreateGuardian">
            <div class="modal-header">
                <h5 id="createGuardianTitle" class="modal-title fw-bold">Registrar tutor y alumno</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @if($feedback->any())
                    <div class="alert alert-danger" role="alert">Revise los campos marcados para completar el registro.</div>
                @endif

                <fieldset class="mb-3">
                    <legend class="fs-6 fw-bold">Datos del tutor</legend>
                    <div class="row g-3">
                        @foreach($tutorFields as [$name, $label, $required])
                            <div class="col-md-4">
                                <label for="alta-{{ $name }}" class="form-label">{{ $label }}{{ $required ? '' : ' (opcional)' }}</label>
                                <input id="alta-{{ $name }}" name="{{ $name }}" class="form-control @if($feedback->has($name)) is-invalid @endif"
                                    value="{{ old($name) }}" maxlength="100" @required($required) aria-describedby="alta-{{ $name }}-error">
                                <div id="alta-{{ $name }}-error" class="invalid-feedback">{{ $feedback->first($name) ?: 'Ingrese este dato.' }}</div>
                            </div>
                        @endforeach

                        <div class="col-md-6">
                            <label for="alta-email" class="form-label">Correo electrónico</label>
                            <input id="alta-email" name="email" type="email" class="form-control @if($feedback->has('email')) is-invalid @endif"
                                value="{{ old('email') }}" autocomplete="email" maxlength="255" required aria-describedby="alta-email-error">
                            <div id="alta-email-error" class="invalid-feedback">{{ $feedback->first('email') ?: 'Ingrese un correo electrónico válido.' }}</div>
                        </div>
                        <div class="col-md-6">
                            <label for="alta-phone" class="form-label">Teléfono (opcional)</label>
                            <input id="alta-phone" name="phone" type="tel" class="form-control @if($feedback->has('phone')) is-invalid @endif"
                                value="{{ old('phone') }}" autocomplete="tel-national" inputmode="numeric" pattern="[0-9]{10}"
                                maxlength="10" aria-describedby="alta-phone-error">
                            <div id="alta-phone-error" class="invalid-feedback">{{ $feedback->first('phone') ?: 'Ingrese un teléfono de 10 dígitos.' }}</div>
                        </div>
                        <div class="col-md-6">
                            <label for="alta-relationship" class="form-label">Parentesco con los alumnos</label>
                            <select id="alta-relationship" name="relationship" class="form-select @if($feedback->has('relationship')) is-invalid @endif"
                                required aria-describedby="alta-relationship-error">
                                <option value="">Seleccione el parentesco</option>
                                @foreach(['padre' => 'Padre', 'madre' => 'Madre', 'tutor_legal' => 'Tutor legal'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('relationship') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div id="alta-relationship-error" class="invalid-feedback">{{ $feedback->first('relationship') ?: 'Seleccione el parentesco.' }}</div>
                        </div>
                        <div class="col-md-6">
                            <label for="alta-password" class="form-label">Contraseña inicial</label>
                            <input id="alta-password" name="password" type="password" class="form-control @if($feedback->has('password')) is-invalid @endif"
                                autocomplete="new-password" minlength="8" maxlength="72" required aria-describedby="alta-password-help alta-password-error">
                            <div id="alta-password-help" class="form-text">Use al menos 8 caracteres.</div>
                            <div id="alta-password-error" class="invalid-feedback">{{ $feedback->first('password') ?: 'Ingrese una contraseña de al menos 8 caracteres.' }}</div>
                        </div>
                    </div>
                </fieldset>

                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <h6 class="fw-bold m-0">Alumnos</h6>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addStudent" hidden>
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Agregar otro alumno
                    </button>
                </div>
                @if($feedback->has('students'))
                    <p class="text-danger small" role="alert">{{ $feedback->first('students') }}</p>
                @endif
                <div id="guardianStudents">
                    @foreach($studentRows as $index => $data)
                        @include('admin.guardians.student-fields', ['index' => $index, 'number' => $loop->iteration, 'data' => (array) $data])
                    @endforeach
                </div>
                <template id="guardianStudentTemplate">
                    @include('admin.guardians.student-fields', ['index' => '__INDEX__', 'number' => '', 'data' => []])
                </template>

                <div class="border rounded p-3">
                    <div class="form-check">
                        <input id="alta-consent" name="consent_accepted" type="checkbox" value="1" class="form-check-input @if($feedback->has('consent_accepted')) is-invalid @endif"
                            @checked(old('consent_accepted') === '1') required aria-describedby="alta-consent-error">
                        <label class="form-check-label" for="alta-consent">
                            Confirmo que el tutor otorgó su consentimiento para el tratamiento de los datos de todos los alumnos incluidos conforme al aviso de privacidad de la institución.
                        </label>
                        <div id="alta-consent-error" class="invalid-feedback">{{ $feedback->first('consent_accepted') ?: 'Confirme que el tutor otorgó su consentimiento.' }}</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Guardar registro</button>
            </div>
        </form>
    </div>
</div>

<script>
    (() => {
        const form = document.getElementById('createGuardianForm');
        const rows = document.getElementById('guardianStudents');
        const template = document.getElementById('guardianStudentTemplate');
        const add = document.getElementById('addStudent');
        let nextIndex = Math.max(-1, ...Array.from(rows.children, (row) => Number(row.dataset.studentRow) || 0)) + 1;

        function updateRows() {
            Array.from(rows.children).forEach((row, index) => {
                row.querySelector('[data-student-number]').textContent = index + 1;
                row.querySelector('[data-remove-student]').hidden = rows.children.length === 1;
            });
        }

        add.hidden = false;
        updateRows();
        add.addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
            updateRows();
            const row = rows.lastElementChild;
            row.classList.add('student-row-enter');
            row.querySelector('input').focus();
        });
        rows.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-remove-student]');
            if (remove && rows.children.length > 1) {
                const row = remove.closest('[data-student-row]');
                const next = row.nextElementSibling ?? row.previousElementSibling;
                row.remove();
                updateRows();
                next.querySelector('input').focus();
            }
        });

        form.noValidate = true;
        form.addEventListener('submit', (event) => {
            form.classList.add('was-validated');
            if (!form.checkValidity()) {
                event.preventDefault();
                form.querySelector('input:invalid, select:invalid')?.focus();
            }
        });
        form.addEventListener('input', (event) => {
            event.target.classList.remove('is-invalid');
        });
    })();
</script>
