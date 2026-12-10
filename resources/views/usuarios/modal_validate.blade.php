<div class="modal fade" id="modal{{ $user->id }}" tabindex="-1" aria-labelledby="titulo-perfiles-{{ $user->id }}" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('usuarios.update', $user) }}" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h2 class="modal-title h5" id="titulo-perfiles-{{ $user->id }}">Perfiles de {{ $user->name }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @foreach (\App\Models\UserRole::LABELS as $role => $label)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role }}"
                            id="role-{{ $user->id }}-{{ $role }}" @checked($user->roles->contains('role', $role))>
                        <label class="form-check-label" for="role-{{ $user->id }}-{{ $role }}">{{ $label }}</label>
                    </div>
                @endforeach
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar perfiles</button>
            </div>
        </form>
    </div>
</div>
