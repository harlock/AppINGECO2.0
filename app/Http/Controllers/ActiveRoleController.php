<?php

namespace App\Http\Controllers;

use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActiveRoleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $role = (int) $request->validate(['role' => 'required|integer'])['role'];
        $user = $request->user();
        abort_unless($user->roles()->where('role', $role)->exists(), 403);

        $request->session()->put('active_role.' . $user->id, $role);

        if ($role === UserRole::REVIEWER && $request->boolean('open_reviews')) {
            return redirect()->route('list.art');
        }

        return redirect()->route('home');
    }
}
