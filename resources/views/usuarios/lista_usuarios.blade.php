@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <h1 class="h2 mb-3">Usuarios y perfiles</h1>
    @include('components.operation-feedback')

    <form action="{{ route('home.users') }}" class="article-panel row g-3 mx-0 mb-4">
        <label class="col-md">Nombre o correo
            <input name="texto" value="{{ $texto }}" class="form-control">
        </label>
        <label class="col-md-auto">Verificación del correo
            <select class="form-select" name="verificacion">
                <option value="">Todos</option>
                <option value="verificado" @selected($verification === 'verificado')>Verificado</option>
                <option value="pendiente" @selected($verification === 'pendiente')>Pendiente</option>
            </select>
        </label>
        <label class="col-md-2">Año de registro
            <input name="anio" type="number" min="2010" max="{{ now()->year }}" value="{{ $anio }}" class="form-control">
        </label>
        <div class="col-md-auto align-self-end"><button class="btn btn-primary">Buscar</button></div>
    </form>

    <p class="article-help" id="users-results-title">{{ $filtro_usuarios->total() }} cuentas encontradas</p>
    <section class="user-results-scroll" aria-labelledby="users-results-title" tabindex="0">
        @forelse ($filtro_usuarios as $user)
            <article class="article-panel mb-3">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                    <div>
                        <h2 class="h5 mb-1">{{ $user->name }} {{ $user->ap_paterno }} {{ $user->ap_materno }}</h2>
                        <p class="article-help mb-0">{{ $user->email }}</p>
                    </div>
                    @if ($user->hasVerifiedEmail())
                        <span class="badge bg-success">Correo verificado</span>
                    @else
                        <span class="badge bg-warning text-dark">Correo pendiente</span>
                    @endif
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Perfiles asignados">
                    @foreach ($user->roles->sortBy('role') as $assignment)
                        <span class="badge bg-light border text-dark">
                            {{ \App\Models\UserRole::LABELS[$assignment->role] ?? $assignment->role }}
                            @if (in_array((int) $assignment->role, [2, 4], true))
                                · {{ $assignment->mesa?->descripcion ?? 'Sin mesa' }}
                            @endif
                        </span>
                    @endforeach
                </div>
                @include('usuarios.role-editor')
            </article>
        @empty
            <p class="article-panel">No se encontraron cuentas con esos filtros.</p>
        @endforelse
        {{ $filtro_usuarios->links() }}
    </section>
</div>
<script>
    document.querySelectorAll('[data-mesa-role]').forEach(group => {
        const checkbox = group.closest('form').querySelector(`input[data-role="${group.dataset.mesaRole}"]`);
        const select = group.querySelector('select');
        const sync = () => {
            group.hidden = !checkbox.checked;
            select.required = checkbox.checked;
            select.disabled = !checkbox.checked;
        };
        checkbox.addEventListener('change', sync);
        sync();
    });
</script>
@endsection
