@php
    $user = auth()->user();
    $navigation = [
        'Asistencia' => ['bi-clipboard-check', [
            ['attendance.overview.index', 'attendance.overview.*', 'Control de asistencias', 'bi-person-check', $user->canViewAllStudentAttendance() || $user->canViewAllTeacherAttendance()],
            ['admin.attendance.txt.index', 'admin.attendance.txt.*', 'Importar asistencia TXT', 'bi-file-earmark-arrow-up', $user->can('attendance.txt.import')],
            ['teacher.attendance.index', 'teacher.attendance.*', 'Reporte docente', 'bi-file-earmark-bar-graph', $user->can('teacher.attendance.view')],
            ['admin.teacher-attendance.index', 'admin.teacher-attendance.*', 'Asistencia docente', 'bi-person-lines-fill', $user->can('attendance.teachers.view')],
        ]],
        'Comunidad escolar' => ['bi-people', [
            ['admin.groups.index', 'admin.groups.*', 'Grupos', 'bi-grid', $user->can('groups.view')],
            ['admin.students.index', ['admin.students.index', 'admin.students.credential'], 'Estudiantes', 'bi-mortarboard', $user->can('students.view')],
            ['admin.teachers.index', 'admin.teachers.*', 'Docentes', 'bi-person-video3', $user->can('teachers.view')],
            ['admin.guardians.index', 'admin.guardians.*', 'Tutores', 'bi-person-hearts', $user->can('guardians.view')],
            ['parent.dashboard', 'parent.*', 'Portal de tutores', 'bi-house-heart', $user->can('parent.portal')],
            ['admin.students.import.index', 'admin.students.import.*', 'Importar estudiantes CSV', 'bi-file-earmark-arrow-up', $user->can('students.import')],
            ['admin.students.tutors-import.index', 'admin.students.tutors-import.*', 'Vincular tutores CSV', 'bi-link-45deg', $user->can('students.import') && $user->can('guardians.manage')],
        ]],
        'Administración' => ['bi-sliders', [
            ['admin.pending-registrations.index', 'admin.pending-registrations.*', 'Solicitudes', 'bi-inbox', $user->can('registrations.view')],
            ['admin.users.index', 'admin.users.*', 'Usuarios', 'bi-person-gear', $user->can('users.manage')],
            ['admin.roles.index', 'admin.roles.*', 'Roles y permisos', 'bi-shield-lock', $user->can('roles.manage')],
            ['admin.whatsapp.index', 'admin.whatsapp.*', 'WhatsApp', 'bi-whatsapp', $user->can('whatsapp.manage')],
        ]],
    ];
@endphp

<nav class="navbar navbar-expand-xl navbar-dark navbar-custom school-nav" aria-label="Navegación principal">
    <div class="container-fluid school-nav-shell">
        <a class="navbar-brand school-brand" href="{{ route('dashboard') }}">
            <span class="school-brand-icon"><i class="bi bi-qr-code-scan" aria-hidden="true"></i></span>
            <span>Asistencia Bachillerato</span>
        </a>
        <button class="navbar-toggler school-nav-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#schoolNavigation"
            aria-controls="schoolNavigation" aria-expanded="false" aria-label="Alternar navegación">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div id="schoolNavigation" class="collapse navbar-collapse school-nav-panel">
            <ul class="navbar-nav school-nav-links">
                @if($user->isAdmin())
                    <li class="nav-item">
                        <a class="nav-link school-nav-link @if(request()->routeIs('dashboard')) active @endif" href="{{ route('dashboard') }}"
                            @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                            <i class="bi bi-speedometer2" aria-hidden="true"></i> Inicio
                        </a>
                    </li>
                @endif

                @foreach($navigation as $label => [$icon, $items])
                    @php
                        $items = collect($items)->filter(fn ($item) => $item[4]);
                        $active = $items->contains(fn ($item) => request()->routeIs(...(array) $item[1]));
                    @endphp
                    @if($items->isNotEmpty())
                        <li class="nav-item dropdown">
                            <button class="nav-link dropdown-toggle school-nav-link {{ $active ? 'active' : '' }}" type="button"
                                data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                            </button>
                            <ul class="dropdown-menu school-nav-menu">
                                @foreach($items as [$route, $pattern, $name, $itemIcon])
                                    @php($current = request()->routeIs(...(array) $pattern))
                                    <li>
                                        <a class="dropdown-item {{ $current ? 'active' : '' }}" href="{{ route($route) }}"
                                            @if($current) aria-current="page" @endif>
                                            <i class="bi {{ $itemIcon }}" aria-hidden="true"></i> {{ $name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endif
                @endforeach
            </ul>

            <div class="school-nav-actions">
                @can('scan.use')
                    <a class="school-nav-scan @if(request()->routeIs('scan.*')) active @endif" href="{{ route('scan.index') }}"
                        @if(request()->routeIs('scan.*')) aria-current="page" @endif>
                        <i class="bi bi-qr-code-scan" aria-hidden="true"></i> Escaneo
                    </a>
                @endcan

                <div class="dropdown school-account">
                    <button class="school-account-toggle dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="school-account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                        <span class="school-account-text">
                            <span class="school-account-name">{{ $user->name }}</span>
                            <small>{{ $user->accessRole?->name ?? $user->role }}</small>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end school-nav-menu">
                        <li>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item">
                                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Cerrar sesión
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>
