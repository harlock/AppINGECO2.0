<details @if ((string) old('edited_user', session('edited_user')) === (string) $user->id) open @endif>
    <summary class="text-primary">Editar perfiles</summary>
    <form class="mt-3" action="{{ route('usuarios.update', $user) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="edited_user" value="{{ $user->id }}">
        <fieldset>
            <legend class="h6">Perfiles de la cuenta</legend>
            @if (!$user->hasVerifiedEmail())
                <p class="article-help small">Cuando el usuario confirme su correo, podrás asignarle perfiles adicionales desde aquí.</p>
            @endif
            <div class="row g-2">
                @foreach (\App\Models\UserRole::LABELS as $role => $label)
                    @php
                        $assigned = $user->roles->contains('role', $role);
                        $checked = (string) old('edited_user') === (string) $user->id
                            ? in_array($role, (array) old('roles', [])) : $assigned;
                    @endphp
                    <div class="col-sm-6">
                        <label class="article-upload">
                            <input class="form-check-input me-1" type="checkbox" name="roles[]" value="{{ $role }}" data-role="{{ $role }}"
                                @checked($checked) @disabled(!$user->hasVerifiedEmail() && !$assigned && $role !== \App\Models\UserRole::AUTHOR)>
                            {{ $label }}
                        </label>
                    </div>
                @endforeach
            </div>
            @foreach ([
                \App\Models\UserRole::REVIEWER => ['reviewer_mesa', 'Mesa de revisión'],
                \App\Models\UserRole::LEADER => ['leader_mesa', 'Mesa de liderazgo'],
            ] as $mesaRole => [$field, $label])
                @php
                    $editing = (string) old('edited_user') === (string) $user->id;
                    $selectedMesa = $editing ? old($field) : $user->mesaForRole($mesaRole);
                    $hasRole = $editing ? in_array($mesaRole, (array) old('roles', [])) : $user->roles->contains('role', $mesaRole);
                @endphp
                <div class="mt-3" data-mesa-role="{{ $mesaRole }}" @if (!$hasRole) hidden @endif>
                    <label class="form-label" for="{{ $field }}-{{ $user->id }}">{{ $label }}</label>
                    <select class="form-select" id="{{ $field }}-{{ $user->id }}" name="{{ $field }}" @required($hasRole)>
                        <option value="">Selecciona una mesa</option>
                        @foreach ($leadershipMesas as $mesa)
                            @php($occupied = $mesaRole === \App\Models\UserRole::LEADER && $occupiedLeadership->get($mesa->id_mesa, collect())->contains(fn ($role) => (int) $role->user_id !== (int) $user->id))
                            <option value="{{ $mesa->id_mesa }}" @selected((string) $selectedMesa === (string) $mesa->id_mesa) @disabled($occupied)>
                                {{ $mesa->descripcion }}{{ $occupied ? ' (ya tiene líder)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </fieldset>
        <div class="article-actions d-flex flex-wrap align-items-center gap-3">
            <button class="btn btn-primary">Guardar perfiles</button>
        </div>
    </form>
</details>
