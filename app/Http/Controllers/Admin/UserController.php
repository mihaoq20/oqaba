<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::with('role');

        if ($request->filled('search')) {
            $query->where(fn($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%")
            );
        }

        if ($request->filled('role')) {
            $query->whereHas('role', fn($r) => $r->where('name', $request->role));
        }

        $users = $query->latest()->paginate(20)->withQueryString();
        $roles = Role::all();

        return view('admin.users.index', compact('users', 'roles'));
    }

    public function show(int $id): View
    {
        $user = User::with(['role', 'orders' => fn($q) => $q->latest()->take(10), 'referralsMade.referred'])->findOrFail($id);
        return view('admin.users.show', compact('user'));
    }

    public function updateRole(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $user = User::findOrFail($id);
        $user->update(['role_id' => $request->role_id]);

        return redirect()->route('admin.users.index')->with('success', 'User role updated.');
    }

    public function destroy(int $id): RedirectResponse
    {
        if ($id === auth()->id()) {
            return redirect()->back()->with('error', 'You cannot delete your own account.');
        }

        $user = User::findOrFail($id);
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User deleted successfully.');
    }
}