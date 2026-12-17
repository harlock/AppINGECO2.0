@php
    $account = auth()->user();
    $activeRole = $account->activeRole();
    $isAdmin = $activeRole === \App\Models\UserRole::ADMIN;
    $isAuthor = $activeRole === \App\Models\UserRole::AUTHOR;
    $roleLabel = \App\Models\UserRole::LABELS[$activeRole];
    $groups = $isAdmin ? [
        'Expedientes' => [
            ['home', 'Inicio'],
            ['art.admin', 'Trabajos recibidos'],
            ['withdrawals.index', 'Solicitudes de retiro'],
            ['withdrawals.archive', 'Artículos retirados'],
        ],
        'Usuarios' => [
            ['home.users', 'Usuarios y perfiles'],
            ['usuarios.index', 'Líderes de mesa'],
            ['list.revisores', 'Árbitros'],
        ],
        'Configuración' => [
            ['periodos.create', 'Periodos de recepción'],
            ['submission.catalog.index', 'Catálogos del registro'],
        ],
    ] : ($isAuthor ? [
        'Mis trabajos' => [
            ['home', 'Inicio'],
            ['enviar_articulo.create', 'Registrar artículo'],
            ['show.art', 'Mis expedientes'],
            ['actualizar_archivos', 'Actualizar archivos'],
            ['withdrawals.archive', 'Artículos retirados'],
        ],
    ] : ($activeRole === \App\Models\UserRole::LEADER ? [
        'Mesa' => [
            ['home', 'Inicio'],
            ['lideres.index', 'Asignación de trabajos'],
            ['vista.artic.rev', 'Seguimiento de mesa'],
        ],
    ] : [
        'Evaluación' => [
            ['home', 'Inicio'],
            ['list.art', 'Bandeja de revisión'],
        ],
    ]));
@endphp

<aside class="admin-sidebar" aria-label="Panel de {{ $roleLabel }}">
    <div class="admin-sidebar-brand">
        <a href="{{ route('home') }}">INGECO</a>
        <span>{{ $roleLabel }}</span>
    </div>
    <details class="admin-sidebar-menu" open>
        <summary>Menú de {{ $roleLabel }}</summary>
        <nav class="admin-sidebar-links" aria-label="Navegación de {{ $roleLabel }}">
            @foreach ($groups as $label => $links)
                <p class="admin-sidebar-heading">{{ $label }}</p>
                <ul>
                    @foreach ($links as [$route, $text])
                        @php
                            $active = request()->routeIs($route)
                                || ($route === 'art.admin' && request()->routeIs('article.reopen.*'))
                                || ($route === 'periodos.create' && request()->routeIs('periodos.*'))
                                || ($route === 'submission.catalog.index' && request()->routeIs('mesas.*'));
                        @endphp
                        @if ($route === 'enviar_articulo.create' && !$periodoActivo)
                            <li><span class="admin-sidebar-disabled">Registrar artículo <small>Recepción cerrada</small></span></li>
                        @else
                            <li><a href="{{ route($route) }}" @if ($active) aria-current="page" @endif>{{ $text }}</a></li>
                        @endif
                    @endforeach
                </ul>
            @endforeach
            <p class="admin-sidebar-heading">Documentos</p>
            <ul>
                <li><a href="{{ route('resource-documents.index') }}" @if (request()->routeIs('resource-documents.*')) aria-current="page" @endif>Formatos y requisitos</a></li>
            </ul>
        </nav>
        <div class="admin-sidebar-account">
            <p class="mb-1 fw-semibold">{{ $account->name }}</p>
            <a href="{{ route('show.profile') }}">Mi perfil</a>
            @if ($account->roles->count() > 1)
                <form method="POST" action="{{ route('roles.active') }}" class="mt-3">
                    @csrf
                    <label class="form-label" for="admin-active-role">Perfil activo</label>
                    <select class="form-select form-select-sm" name="role" id="admin-active-role">
                        @foreach ($account->roles as $assignment)
                            <option value="{{ $assignment->role }}" @selected($account->activeRole() === (int) $assignment->role)>
                                {{ \App\Models\UserRole::LABELS[$assignment->role] }}
                            </option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary mt-2">Cambiar perfil</button>
                </form>
            @endif
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button class="btn btn-sm btn-outline-secondary">Cerrar sesión</button>
            </form>
        </div>
    </details>
</aside>
<script>
    (() => {
        const menu = document.querySelector('.admin-sidebar-menu');
        const desktop = window.matchMedia('(min-width: 1024px)');
        const sync = () => { menu.open = desktop.matches; };
        desktop.addEventListener('change', sync);
        sync();
    })();
</script>
