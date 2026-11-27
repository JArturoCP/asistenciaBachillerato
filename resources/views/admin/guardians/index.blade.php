@extends('layouts.app')

@section('header')
        <div class="d-flex justify-content-between align-items-center">
            <h2 class="h4 font-weight-bold text-dark mb-0">
                <i class="bi bi-shield-check text-info me-2"></i> Padres de Familia y Consentimiento LFPDPPP
            </h2>
            <div>
                <button class="btn btn-info text-white btn-sm fw-semibold me-2" data-bs-toggle="modal" data-bs-target="#modalLinkStudent">
                    <i class="bi bi-link-45deg me-1"></i> Vinculación Alumno & Consentimiento
                </button>
                @can('guardians.manage')
                    @can('students.create')
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateGuardian">
                            <i class="bi bi-person-plus me-1"></i> Registrar tutor y alumno
                        </button>
                    @endcan
                @endcan
            </div>
        </div>
@endsection

@section('content')
    @php
        $canManageBulk = auth()->user()->isAdmin() && auth()->user()->can('guardians.manage');
    @endphp

    <!-- Info Banner LFPDPPP -->
    <div class="alert alert-light border card-custom p-3 mb-4">
        <div class="d-flex align-items-center">
            <i class="bi bi-shield-lock-fill text-success fs-3 me-3"></i>
            <div>
                <h6 class="fw-bold mb-1">Cumplimiento Normativo LFPDPPP</h6>
                <p class="mb-0 small text-muted">
                    Al ser los estudiantes en su mayoría menores de edad, el tratamiento de sus datos personales requiere el consentimiento expreso e informado del padre o tutor legal mediante el Aviso de Privacidad.
                </p>
            </div>
        </div>
    </div>

    <!-- Guardians Table -->
    <div class="card card-custom p-4 bg-white">
        @if($canManageBulk)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <button id="openGuardianPasswordReset" type="button" class="btn btn-outline-primary btn-sm"
                    data-bs-toggle="modal" data-bs-target="#modalResetGuardianPasswords" disabled>
                    <i class="bi bi-key me-1" aria-hidden="true"></i> Restablecer contraseñas
                </button>
                <button id="openGuardianConsent" type="button" class="btn btn-outline-primary btn-sm"
                    data-bs-toggle="modal" data-bs-target="#modalGuardianConsent" disabled>
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i> Cambiar estado de consentimiento
                </button>
                <span id="guardianResetSelection" class="small text-muted" aria-live="polite">0 tutores seleccionados</span>
            </div>
        @endif
        <div class="table-responsive">
            <table class="table table-hover align-middle table-custom mb-0">
                <thead>
                    <tr>
                        @if($canManageBulk)
                            <th scope="col">
                                <input id="selectAllGuardianPasswords" type="checkbox" class="form-check-input"
                                    aria-label="Seleccionar todos los tutores disponibles">
                            </th>
                        @endif
                        <th>Tutor / Representante</th>
                        <th>Parentesco</th>
                        <th>Correo de Alertas</th>
                        <th>Teléfono</th>
                        <th>Hijo(s) Representado(s)</th>
                        <th>Estado Consentimiento LFPDPPP</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($guardians as $guardian)
                        <tr>
                            @if($canManageBulk)
                                <td>
                                    @if($guardian->user->isParent())
                                        <input class="form-check-input" type="checkbox" name="guardian_ids[]" value="{{ $guardian->id }}"
                                            form="resetGuardianPasswords" aria-label="Seleccionar a {{ $guardian->user->nombre_completo }}">
                                    @endif
                                </td>
                            @endif
                            <td>
                                <div class="fw-bold text-dark">{{ $guardian->user->nombre_completo }}</div>
                                <small class="text-muted">{{ $guardian->user->email }}</small>
                            </td>
                            <td>
                                <span class="badge bg-secondary">{{ ucfirst($guardian->parentesco) }}</span>
                            </td>
                            <td>
                                <i class="bi bi-envelope text-primary me-1"></i> {{ $guardian->correo_notificaciones }}
                            </td>
                            <td>{{ $guardian->telefono ?? 'Sin registro' }}</td>
                            <td>
                                @forelse($guardian->estudiantes as $student)
                                    <div class="badge bg-light text-dark border p-2 me-1 mb-1 d-inline-flex align-items-center">
                                        <i class="bi bi-mortarboard-fill text-primary me-1"></i>
                                        <strong>{{ $student->nombre_completo }}</strong> &nbsp;({{ $student->grupo?->nombre_visible ?? 'Sin grupo' }})
                                        <form action="{{ route('admin.guardians.unlinkStudent', [$guardian->id, $student->id]) }}" method="POST" class="d-inline ms-2" onsubmit="return confirmDelete(event, '¿Desvincular a {{ $student->nombre_completo }} de este tutor?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-link text-danger p-0 border-0 ms-1" style="font-size: 0.85rem; line-height: 1;" title="Desvincular Alumno">
                                                <i class="bi bi-x-circle-fill"></i>
                                            </button>
                                        </form>
                                    </div>
                                @empty
                                    <span class="badge bg-warning text-dark">Sin alumnos vinculados</span>
                                @endforelse
                            </td>
                            <td>
                                @php
                                    $activeConsents = $guardian->consentimientos->where('aceptado', true)->whereNull('fecha_revocado')
                                        ->whereIn('estudiante_id', $guardian->estudiantes->modelKeys());
                                    $hasConsent = $guardian->estudiantes->isNotEmpty()
                                        && $activeConsents->unique('estudiante_id')->count() === $guardian->estudiantes->count();
                                    $lastConsent = $activeConsents->sortByDesc('fecha_otorgado')->first();
                                @endphp
                                @if($hasConsent)
                                    <span class="badge bg-success p-2">
                                        <i class="bi bi-shield-check me-1"></i> Aceptado ({{ $lastConsent->fecha_otorgado?->format('d/m/Y') ?? 'Firmado' }})
                                    </span>
                                @else
                                    <span class="badge bg-danger p-2">
                                        <i class="bi bi-exclamation-octagon me-1"></i> Pendiente
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <button class="btn btn-outline-primary btn-sm me-1" data-bs-toggle="modal" data-bs-target="#modalEditGuardian-{{ $guardian->id }}" title="Editar Tutor">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form action="{{ route('admin.guardians.destroyGuardian', $guardian) }}" method="POST" class="d-inline" onsubmit="return confirmDelete(event, '¿Está seguro de eliminar a este Padre/Tutor?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Eliminar Tutor">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>

                                <!-- Modal Edit Guardian -->
                                <div class="modal fade text-start" id="modalEditGuardian-{{ $guardian->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content card-custom">
                                            <form action="{{ route('admin.guardians.updateGuardian', $guardian) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="form_modal_id" value="modalEditGuardian-{{ $guardian->id }}">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i> Editar Padre / Tutor</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    @if($errors->any() && old('form_modal_id') === 'modalEditGuardian-' . $guardian->id)
                                                        <div class="alert alert-danger alert-dismissible fade show small mb-3" role="alert">
                                                            <i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>Verifique los siguientes errores:</strong>
                                                            <ul class="mb-0 mt-1 ps-3">
                                                                @foreach($errors->all() as $error)
                                                                    <li>{{ $error }}</li>
                                                                @endforeach
                                                            </ul>
                                                        </div>
                                                    @endif

                                                    <div class="row">
                                                        <div class="col-md-4 mb-3">
                                                            <label class="form-label fw-semibold">Nombre(s)</label>
                                                            <input type="text" name="nombre" class="form-control @error('nombre') is-invalid @enderror" value="{{ old('nombre', $guardian->user->nombre) }}" required>
                                                        </div>
                                                        <div class="col-md-4 mb-3">
                                                            <label class="form-label fw-semibold">Apellido Paterno</label>
                                                            <input type="text" name="apellido_paterno" class="form-control @error('apellido_paterno') is-invalid @enderror" value="{{ old('apellido_paterno', $guardian->user->apellido_paterno) }}" required>
                                                        </div>
                                                        <div class="col-md-4 mb-3">
                                                            <label class="form-label fw-semibold">Apellido Materno</label>
                                                            <input type="text" name="apellido_materno" class="form-control @error('apellido_materno') is-invalid @enderror" value="{{ old('apellido_materno', $guardian->user->apellido_materno) }}">
                                                        </div>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label fw-semibold">Correo Electrónico (Acceso Portal y Alertas)</label>
                                                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $guardian->user->email) }}" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label fw-semibold">Parentesco con el Estudiante</label>
                                                        <select name="relationship" class="form-select @error('relationship') is-invalid @enderror" required>
                                                            <option value="padre" {{ old('relationship', $guardian->parentesco) == 'padre' ? 'selected' : '' }}>Padre</option>
                                                            <option value="madre" {{ old('relationship', $guardian->parentesco) == 'madre' ? 'selected' : '' }}>Madre</option>
                                                            <option value="tutor_legal" {{ old('relationship', $guardian->parentesco) == 'tutor_legal' ? 'selected' : '' }}>Tutor Legal</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label fw-semibold">Teléfono Celular</label>
                                                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $guardian->telefono) }}">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label fw-semibold">Nueva Contraseña (Opcional)</label>
                                                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" placeholder="Dejar en blanco para no cambiar">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-primary btn-sm">Actualizar Tutor</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManageBulk ? 8 : 7 }}" class="text-center py-4 text-muted">
                                <i class="bi bi-shield-x fs-3 d-block mb-2"></i> No se han registrado padres o tutores aún.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('guardians.manage')
        @can('students.create')
            @include('admin.guardians.create')
        @endcan
    @endcan

    @if($canManageBulk)
        <div class="modal fade" id="modalResetGuardianPasswords" tabindex="-1" aria-labelledby="guardianPasswordResetTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form id="resetGuardianPasswords" class="modal-content card-custom" method="POST" action="{{ route('admin.guardians.resetPasswords') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 id="guardianPasswordResetTitle" class="modal-title">Restablecer contraseñas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        La contraseña de las cuentas seleccionadas se cambiará a <code>{{ \App\Models\Tutor::DEFAULT_PASSWORD }}</code>.
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-secondary btn-sm" type="button" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-primary btn-sm" type="submit">Confirmar restablecimiento</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="modal fade" id="modalGuardianConsent" tabindex="-1" aria-labelledby="guardianConsentTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form id="updateGuardianConsent" class="modal-content card-custom" method="POST" action="{{ route('admin.guardians.updateConsentStatus') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 id="guardianConsentTitle" class="modal-title">Cambiar estado de consentimiento</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>El estado se aplica a los alumnos vinculados con los tutores seleccionados.</p>
                        <label for="guardianConsentStatus" class="form-label">Estado de consentimiento LFPDPPP</label>
                        <select id="guardianConsentStatus" name="consent_status" class="form-select" required>
                            <option value="">Seleccione un estado</option>
                            <option value="accepted">Aceptado</option>
                            <option value="pending">Pendiente</option>
                        </select>
                        <div id="guardianConsentConfirmation" class="form-check mt-3" hidden>
                            <input id="guardianConsentConfirmed" class="form-check-input" name="consent_confirmed" type="checkbox" value="1">
                            <label class="form-check-label" for="guardianConsentConfirmed">
                                Confirmo que los tutores otorgaron su consentimiento para los alumnos vinculados.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-secondary btn-sm" type="button" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-primary btn-sm" type="submit">Confirmar cambio</button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            (() => {
                const selectAll = document.getElementById('selectAllGuardianPasswords');
                const open = document.getElementById('openGuardianPasswordReset');
                const openConsent = document.getElementById('openGuardianConsent');
                const consentForm = document.getElementById('updateGuardianConsent');
                const consentStatus = document.getElementById('guardianConsentStatus');
                const confirmation = document.getElementById('guardianConsentConfirmation');
                const confirmed = document.getElementById('guardianConsentConfirmed');
                const status = document.getElementById('guardianResetSelection');
                const choices = Array.from(document.querySelectorAll('input[form="resetGuardianPasswords"]'));

                function updateSelection() {
                    const count = choices.filter((choice) => choice.checked).length;
                    selectAll.checked = count > 0 && count === choices.length;
                    selectAll.indeterminate = count > 0 && count < choices.length;
                    open.disabled = count === 0;
                    openConsent.disabled = count === 0;
                    status.textContent = count === 1 ? '1 tutor seleccionado' : `${count} tutores seleccionados`;
                }

                selectAll.disabled = choices.length === 0;
                selectAll.addEventListener('change', () => {
                    choices.forEach((choice) => { choice.checked = selectAll.checked; });
                    updateSelection();
                });
                choices.forEach((choice) => choice.addEventListener('change', updateSelection));
                consentStatus.addEventListener('change', () => {
                    const accepting = consentStatus.value === 'accepted';
                    confirmation.hidden = !accepting;
                    confirmed.required = accepting;
                    confirmed.checked = false;
                });
                consentForm.addEventListener('formdata', ({ formData }) => {
                    choices.filter((choice) => choice.checked).forEach((choice) => {
                        formData.append('guardian_ids[]', choice.value);
                    });
                });
                updateSelection();
            })();
        </script>
    @endif

    <!-- Modal Link Student & Consent -->
    <div class="modal fade" id="modalLinkStudent" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content card-custom">
                <form action="{{ route('admin.guardians.linkStudent') }}" method="POST">
                    @csrf
                    <input type="hidden" name="form_modal_id" value="modalLinkStudent">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="bi bi-shield-check text-info me-2"></i> Vinculación & Registro de Consentimiento LFPDPPP</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if($errors->any() && old('form_modal_id') === 'modalLinkStudent')
                            <div class="alert alert-danger alert-dismissible fade show small mb-3" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>Verifique los siguientes errores:</strong>
                                <ul class="mb-0 mt-1 ps-3">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">Padre / Tutor</label>
                                <select name="guardian_id" class="form-select @error('guardian_id') is-invalid @enderror" required>
                                    <option value="">-- Seleccionar Tutor --</option>
                                    @foreach($guardians as $guardian)
                                        <option value="{{ $guardian->id }}" {{ old('guardian_id') == $guardian->id ? 'selected' : '' }}>{{ $guardian->user->nombre_completo }} ({{ $guardian->user->email }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">Estudiante Representado</label>
                                <select name="student_id" class="form-select @error('student_id') is-invalid @enderror" required {{ $students->isEmpty() ? 'disabled' : '' }}>
                                    @if($students->isEmpty())
                                        <option value="" disabled selected>-- No hay estudiantes sin tutor --</option>
                                    @else
                                        <option value="">-- Seleccionar Alumno --</option>
                                        @foreach($students as $student)
                                            <option value="{{ $student->id }}" {{ old('student_id') == $student->id ? 'selected' : '' }}>{{ $student->nombre_completo }} ({{ $student->grupo?->nombre_visible ?? 'Sin grupo' }})</option>
                                        @endforeach
                                    @endif
                                </select>
                                <small class="text-muted d-block mt-1"><i class="bi bi-info-circle me-1"></i> Solo se muestran alumnos que no tienen un tutor vinculado</small>
                            </div>
                        </div>

                        <div class="p-3 bg-light border rounded">
                            <div class="form-check">
                                <input class="form-check-input @error('consent_accepted') is-invalid @enderror" type="checkbox" name="consent_accepted" id="consentCheck" value="1" required>
                                <label class="form-check-label fw-semibold text-dark" for="consentCheck">
                                    El tutor otorga su consentimiento expreso e informado para el tratamiento de datos personales de su representado menor de edad conforme al <a href="#" onclick="alert('Aviso de Privacidad conforme a la LFPDPPP registrado.'); return false;">Aviso de Privacidad LFPDPPP</a> de la institución.
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-info text-white btn-sm fw-semibold">Registrar Vinculación y Firma</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
