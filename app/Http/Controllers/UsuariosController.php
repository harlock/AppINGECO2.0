<?php

namespace App\Http\Controllers;

use App\Models\Mesa;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class UsuariosController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $usuariosRegistrados = User::forMesaRole(UserRole::LEADER)
            ->whereNull('user_roles.mesa_id')->get();
        $usuariosAsignados = User::forMesaRole(UserRole::LEADER)
            ->join('mesas', 'mesas.id_mesa', '=', 'user_roles.mesa_id')
            ->addSelect('mesas.descripcion')->get();
        $mesas = Mesa::whereNotIn('id_mesa', DB::table('user_roles')
            ->where('role', UserRole::LEADER)->whereNotNull('mesa_id')->select('mesa_id'))->get();

        return view("usuarios.index", compact("usuariosAsignados", "usuariosRegistrados", "mesas"));
    }


    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }
    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'usuario' => 'required|integer',
            'mesa' => 'nullable|integer|exists:mesas,id_mesa',
            'accion' => 'required|integer|in:2,4',
        ]);

        DB::transaction(function () use ($request, $validated) {
            $user = User::whereNull('merged_into')->lockForUpdate()->findOrFail($validated['usuario']);
            $before = $user->roles()->pluck('mesa_id', 'role')->all();
            $role = (int) $validated['accion'];
            abort_unless(array_key_exists($role, $before), 422);

            $mesaId = $validated['mesa'] ?? null;
            $mesa = $mesaId === null ? null : Mesa::lockForUpdate()->findOrFail($mesaId);
            if ($mesa && $role === UserRole::LEADER) {
                abort_if(UserRole::where('role', $role)->where('mesa_id', $mesa->id_mesa)
                    ->where('user_id', '!=', $user->id)->exists(), 422, 'La mesa ya tiene líder.');
            }

            $user->roles()->where('role', $role)->update(['mesa_id' => $mesa?->id_mesa]);
            $after = $user->roles()->pluck('mesa_id', 'role')->all();
            if ($before !== $after) {
                UserRole::recordChange($user->id, $request->user()->id, $before, $after);
            }
        });

        return back()->with('success', 'Asignación de mesa actualizada.');
    }
    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show()
    {
        $usuario = Auth::user();
        //dd($usuario);
        return view("auth.profile", compact('usuario'));
    }
    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit()
    {
        $usuario = Auth::user();
        //dd($usuario);
        return view("auth.profile_edit", compact('usuario'));
    }
    public function profileEditSave(Request $request)
    {
        $usuario = Auth::user();

        // Validaciones
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'ap_paterno' => ['required', 'string', 'max:255'],
            'ap_materno' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'numeric', 'digits:10'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Necesitas agregar un nombre.',
            'ap_paterno.required' => 'Necesitas agregar el apellido paterno.',
            'ap_materno.required' => 'Necesitas agregar el apellido materno.',
            'password.confirmed' => 'Las contraseñas deben coincidir.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $registro = User::find($usuario->id);
        $registro->update($request->only(['name', 'ap_paterno', 'ap_materno', 'telefono']));

        if ($request->password) {
            $registro->password = bcrypt($request->password);
            $registro->save();
        }

        return redirect()->route('show.profile')->with('success', 'Perfil correctamente actualizado.');
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'roles' => 'required|array|min:1',
            'roles.*' => ['integer', 'distinct', Rule::in(array_keys(UserRole::LABELS))],
            'leader_mesa' => 'nullable|integer',
            'reviewer_mesa' => 'nullable|integer',
        ]);

        DB::transaction(function () use ($request, $validated, $id) {
            // Serializa cambios de perfiles para conservar al menos una cuenta administradora.
            DB::table('user_roles')->where('role', UserRole::ADMIN)->orderBy('user_id')->lockForUpdate()->get();
            $user = User::whereNull('merged_into')->lockForUpdate()->findOrFail($id);
            $before = $user->roles()->pluck('mesa_id', 'role')->all();
            $roles = array_map('intval', $validated['roles']);
            $added = array_diff($roles, array_keys($before));
            if (!$user->hasVerifiedEmail() && array_diff($added, [UserRole::AUTHOR])) {
                throw ValidationException::withMessages(['roles' => 'La cuenta debe verificar su correo antes de recibir perfiles de trabajo.']);
            }

            if (array_key_exists(UserRole::ADMIN, $before) && !in_array(UserRole::ADMIN, $roles, true)) {
                $otherAdmin = UserRole::where('role', UserRole::ADMIN)->where('user_id', '!=', $user->id)
                    ->whereIn('user_id', User::whereNotNull('email_verified_at')->whereNull('merged_into')->select('id'))
                    ->exists();
                if (!$otherAdmin) {
                    throw ValidationException::withMessages(['roles' => 'Debe quedar al menos una cuenta administradora con correo verificado.']);
                }
            }

            $leadershipMesa = null;
            if (in_array(UserRole::LEADER, $roles, true)) {
                $selectedMesa = $validated['leader_mesa'] ?? $before[UserRole::LEADER] ?? null;
                $leadershipMesa = $selectedMesa ? Mesa::lockForUpdate()->find($selectedMesa) : null;
                if (!$leadershipMesa) {
                    throw ValidationException::withMessages(['leader_mesa' => 'Selecciona una mesa activa para asignar el perfil de liderazgo.']);
                }

                $occupied = UserRole::where('role', UserRole::LEADER)->where('mesa_id', $leadershipMesa->id_mesa)
                    ->where('user_id', '!=', $user->id)->exists();
                if ($occupied) {
                    throw ValidationException::withMessages(['leader_mesa' => 'La mesa seleccionada ya tiene un líder.']);
                }
            }

            $reviewerMesa = null;
            if (in_array(UserRole::REVIEWER, $roles, true)) {
                $selectedMesa = $validated['reviewer_mesa'] ?? $before[UserRole::REVIEWER] ?? null;
                $reviewerMesa = $selectedMesa ? Mesa::lockForUpdate()->find($selectedMesa) : null;
                if (!$reviewerMesa) {
                    throw ValidationException::withMessages(['reviewer_mesa' => 'Selecciona una mesa activa para asignar el perfil de revisión.']);
                }
            }

            $user->roles()->whereNotIn('role', $roles)->delete();
            foreach ($added as $role) {
                $user->roles()->insert(['user_id' => $user->id, 'role' => $role]);
            }
            if ($reviewerMesa) {
                $user->roles()->where('role', UserRole::REVIEWER)->update(['mesa_id' => $reviewerMesa->id_mesa]);
            }
            if ($leadershipMesa) {
                $user->roles()->where('role', UserRole::LEADER)->update(['mesa_id' => $leadershipMesa->id_mesa]);
            }
            $after = $user->roles()->pluck('mesa_id', 'role')->all();
            if ($before !== $after) {
                UserRole::recordChange($user->id, $request->user()->id, $before, $after);
            }
        }, 3);

        return back()->with('success', 'Perfiles actualizados.')->with('edited_user', (int) $id);
    }

    public function deleteRevisor(Request $request, $id)
    {
        $role = (int) ($request->validate(['role' => 'sometimes|integer|in:2,4'])['role'] ?? UserRole::REVIEWER);
        DB::transaction(function () use ($request, $id, $role) {
            $user = User::lockForUpdate()->findOrFail($id);
            if ($request->user()->activeRole() === UserRole::LEADER) {
                $mesa = $request->user()->mesaForRole(UserRole::LEADER);
                abort_unless($role === UserRole::REVIEWER && $mesa !== null
                    && $user->mesaForRole($role) === $mesa, 403);
            } else {
                abort_unless($request->user()->activeRole() === UserRole::ADMIN, 403);
            }
            $before = $user->roles()->pluck('mesa_id', 'role')->all();
            $user->roles()->where('role', $role)->update(['mesa_id' => null]);
            $after = $user->roles()->pluck('mesa_id', 'role')->all();
            if ($before !== $after) {
                UserRole::recordChange($user->id, $request->user()->id, $before, $after);
            }
        });

        return back()->with('success', 'Mesa desvinculada.');
    }

    /**
     * Remove the specified resource from storage.
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, $id)
    {
        DB::transaction(function () use ($id) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_if($user->roles()->where('role', UserRole::ADMIN)->exists(), 422,
                'Retira primero el perfil de administración.');
            abort_if($user->merged_into || User::where('merged_into', $user->id)->exists(), 422,
                'La cuenta conserva historial de consolidación.');
            $user->delete();
        });
        return redirect()->route('home');
    }
}
