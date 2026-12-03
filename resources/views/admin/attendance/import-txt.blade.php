@extends('layouts.app')

@section('header')
    <h1 class="h4 mb-0">Importar asistencia TXT</h1>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-7">
            <form action="{{ route('admin.attendance.txt.store') }}" method="POST" enctype="multipart/form-data" class="card card-custom p-4">
                @csrf
                <div class="mb-3">
                    <label for="fecha" class="form-label fw-semibold">Fecha de asistencia</label>
                    <input id="fecha" name="fecha" type="date" value="{{ old('fecha', $today) }}"
                        max="{{ $today }}" class="form-control @error('fecha') is-invalid @enderror" required>
                    @error('fecha') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label for="archivo" class="form-label fw-semibold">Archivo TXT</label>
                    <input id="archivo" name="archivo" type="file" accept=".txt,text/plain"
                        class="form-control @error('archivo') is-invalid @enderror" aria-describedby="archivoAyuda" required>
                    <div id="archivoAyuda" class="form-text">Use un código de credencial (UUID) por línea, sin encabezado.</div>
                    @error('archivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-file-earmark-arrow-up me-1"></i> Importar asistencia</button>
                </div>
            </form>
        </div>
        <div class="col-lg-5">
            <form action="{{ route('admin.attendance.txt.download') }}" method="GET" class="card card-custom p-4 mb-4">
                <h2 class="h5 mb-3">Obtener códigos de un grupo</h2>
                <div class="mb-3">
                    <label for="grupo_id" class="form-label fw-semibold">Grupo</label>
                    <select id="grupo_id" name="grupo_id" class="form-select @error('grupo_id') is-invalid @enderror" required>
                        <option value="">{{ $groups->isEmpty() ? 'No hay grupos disponibles' : 'Seleccione un grupo' }}</option>
                        @foreach($groups as $group)
                            <option value="{{ $group->id }}" @selected(old('grupo_id') == $group->id)>
                                {{ $group->nombre_visible }} · {{ ucfirst($group->turno) }} · {{ $group->ciclo_escolar }}
                            </option>
                        @endforeach
                    </select>
                    @error('grupo_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">El TXT incluye a todos los alumnos activos del grupo, con un código por línea.</div>
                </div>
                <div>
                    <button type="submit" class="btn btn-outline-primary" @disabled($groups->isEmpty())>
                        <i class="bi bi-download me-1" aria-hidden="true"></i> Descargar códigos TXT
                    </button>
                </div>
            </form>
            @if($result = session('attendanceTxtResult'))
                <section class="card card-custom p-4" aria-labelledby="resultado-txt">
                    <h2 class="h5 mb-3" id="resultado-txt">Resultado del {{ \Carbon\Carbon::parse($result['date'])->format('d/m/Y') }}</h2>
                    <dl class="row mb-0">
                        <dt class="col-9">Asistencias nuevas</dt><dd class="col-3 text-end">{{ $result['created'] }}</dd>
                        <dt class="col-9">Asistencias actualizadas</dt><dd class="col-3 text-end">{{ $result['updated'] }}</dd>
                        <dt class="col-9">Asistencias sin cambios</dt><dd class="col-3 text-end">{{ $result['unchanged'] }}</dd>
                        <dt class="col-9">Códigos repetidos</dt><dd class="col-3 text-end">{{ $result['duplicates'] }}</dd>
                        <dt class="col-9">Códigos sin alumno activo</dt><dd class="col-3 text-end">{{ $result['unmatched'] }}</dd>
                    </dl>
                    @if($result['unmatched'])
                        <p class="small text-muted mb-0">Líneas sin coincidencia{{ $result['unmatched'] > 20 ? ' (primeras 20)' : '' }} {{ implode(', ', $result['unmatchedLines']) }}.</p>
                    @endif
                </section>
            @else
                <p class="text-muted">Los códigos válidos registran presencia para la fecha seleccionada. Se conservan las horas y los retardos registrados.</p>
            @endif
        </div>
    </div>
@endsection
