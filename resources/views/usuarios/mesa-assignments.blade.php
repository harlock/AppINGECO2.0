<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace mesa-workspace py-4 py-md-5">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <h1 class="h2 mb-0">{{ $title }}</h1>
        <a class="btn btn-outline-primary" href="{{ route('home.users') }}">Usuarios y perfiles</a>
    </div>
    @include('components.operation-feedback')

    <section aria-labelledby="unassigned-mesa" class="mb-4">
        <h2 class="h5" id="unassigned-mesa">Pendientes de mesa</h2>
        @forelse ($usuariosRegistrados as $usuario)
            <article class="article-panel mb-2">
                <h3 class="h6">{{ $usuario->name }} {{ $usuario->ap_paterno }} {{ $usuario->ap_materno }}</h3>
                <p class="article-help">{{ $usuario->email }}</p>
                @if ($mesas->isNotEmpty())
                    <form action="{{ route('usuarios.store') }}" method="POST" class="mesa-assign-form">
                        @csrf
                        <input type="hidden" name="usuario" value="{{ $usuario->id }}">
                        <input type="hidden" name="accion" value="{{ $role }}">
                        <label for="mesa-{{ $usuario->id }}">Mesa
                            <select name="mesa" id="mesa-{{ $usuario->id }}" class="form-select" required>
                                <option value="">Selecciona una mesa</option>
                                @foreach ($mesas as $mesa)
                                    <option value="{{ $mesa->id_mesa }}">{{ $mesa->descripcion }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn btn-primary">Asignar mesa</button>
                    </form>
                @else
                    <p class="form-text mb-0">No hay mesas disponibles.</p>
                @endif
            </article>
        @empty
            <p class="article-panel">No hay cuentas pendientes de mesa.</p>
        @endforelse
    </section>

    <section aria-labelledby="assigned-mesa">
        <h2 class="h5" id="assigned-mesa">Asignaciones vigentes</h2>
        @if ($usuariosAsignados->isNotEmpty())
            <label class="form-label d-block mb-3">Buscar por nombre o mesa
                <input class="form-control" type="search" data-mesa-search>
            </label>
        @endif
        @forelse ($usuariosAsignados->sortBy('descripcion') as $usuario)
            <article class="article-panel mb-2" data-mesa-result>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h3 class="h6 mb-1">{{ $usuario->name }} {{ $usuario->ap_paterno }} {{ $usuario->ap_materno }}</h3>
                        <p class="article-help mb-0">{{ $usuario->email }}</p>
                        <p class="mb-0">{{ $usuario->descripcion }}</p>
                    </div>
                    <form action="{{ route('usuarios.store') }}" method="POST" onsubmit="return confirm('¿Desvincular esta mesa?')">
                        @csrf
                        <input type="hidden" name="usuario" value="{{ $usuario->id }}">
                        <input type="hidden" name="accion" value="{{ $role }}">
                        <button class="btn btn-sm btn-outline-danger">Desvincular mesa</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="article-panel">No hay asignaciones vigentes.</p>
        @endforelse
    </section>
</div>
<script>
    (() => {
        const search = document.querySelector('[data-mesa-search]');
        if (!search) return;
        const results = document.querySelectorAll('[data-mesa-result]');
        search.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            results.forEach(result => {
                result.hidden = !result.textContent.toLocaleLowerCase().includes(term);
            });
        });
    })();
</script>
