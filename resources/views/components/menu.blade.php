<nav class="navbar navbar-expand-md navbar-light bg-white shadow-sm">
    <div class="container">
        <a class="navbar-brand" href="{{ route('home') }}">
            <body onload="obtAnioActual()">
            <div>
                INGECO
                <span id="anio_actual"></span>
            </div>
            </body>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarSupportedContent">
            <!-- Left Side Of Navbar -->
            <ul class="navbar-nav me-auto"></ul>

            <!-- Right Side Of Navbar -->
            <ul class="navbar-nav ms-auto">
                <!-- Authentication Links -->
                @auth
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('home') }}">{{ __('Inicio') }}</a>
                    </li>
                    @if(Auth::user()->activeRole() == 4)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ url('lideres') }}">Asignar Revisor</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('vista.artic.rev') }}">Seguimiento de artículos</a>
                        </li>
                    @endif

                    @if(Auth::user()->activeRole() == 5)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('contadores.index') }}">Seguimiento de pagos</a>
                        </li>
                    @endif

                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('resource-documents.index') }}" @if (request()->routeIs('resource-documents.*')) aria-current="page" @endif>Formatos y requisitos</a>
                    </li>

                    <!-- Menu de usuario -->
                    <li class="nav-item dropdown">
                        <a id="navbarDropdown" class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" v-pre>
                            {{ Auth::user()->name }} · {{ \App\Models\UserRole::LABELS[Auth::user()->activeRole()] ?? "Cuenta" }}
                        </a>
                        <div class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                            @if (Auth::user()->roles->count() > 1)
                                <form method="POST" action="{{ route('roles.active') }}" class="px-3 py-2">
                                    @csrf
                                    <label for="active-role" class="form-label">Perfil activo</label>
                                    <select name="role" id="active-role" class="form-select form-select-sm">
                                        @foreach (Auth::user()->roles as $assignment)
                                            <option value="{{ $assignment->role }}" @selected(Auth::user()->activeRole() === (int) $assignment->role)>
                                                {{ \App\Models\UserRole::LABELS[$assignment->role] }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-sm btn-primary mt-2">Cambiar perfil</button>
                                </form>
                            @endif
                            <a href="{{url('profileShow')}}" role="button" class="btn btn-sm btn-outline-primary d-flex justify-content-center"><i class="bi bi-eye"></i> Perfil</a>
                            <a class="dropdown-item d-flex justify-content-center" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                                {{ __('Salir') }}
                            </a>
                            <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                @csrf
                            </form>
                        </div>
                    </li>
                @else
                    @if (Route::has('login'))
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('login') }}">{{ __('Iniciar Sesión') }}</a>
                        </li>
                    @endif
                    @if (Route::has('register'))
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('register') }}">{{ __('Registrarse') }}</a>
                        </li>
                    @endif
                @endauth
            </ul>
        </div>
    </div>
</nav>