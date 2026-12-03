<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Owner only (route middleware). Users are turned off, never deleted, so old records keep their names. */
class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('users/index', [
            'users' => User::with('branch:id,name')->orderByDesc('active')->orderBy('role')->orderBy('name')->get()
                ->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value,
                    'branch_id' => $u->branch_id, 'branch' => $u->branch?->name, 'active' => $u->active,
                ]),
            'branches' => Branch::orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $request->validate(['password' => ['required', Password::min(8)]]);

        // owner-made accounts are trusted: no email check (the shop has no mail setup)
        User::create([...$data, 'password' => $request->input('password'), 'active' => true])->forceFill(['email_verified_at' => now()])->save();

        return to_route('users.index')->with('success', 'User added. Give them their email and temporary password.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $active = $request->boolean('active', true);
        if ($user->is($request->user()) && (! $active || $data['role'] !== Role::Owner->value)) {
            throw ValidationException::withMessages(['active' => 'You cannot turn off or demote your own account.']);
        }

        $user->update([...$data, 'active' => $active]);
        if ($request->filled('password')) {
            $request->validate(['password' => [Password::min(8)]]);
            $user->update(['password' => $request->input('password')]);
        }

        return to_route('users.index')->with('success', 'User saved.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($user)],
            'role' => ['required', Rule::enum(Role::class)],
            'branch_id' => [Rule::requiredIf($request->input('role') !== Role::Owner->value), 'nullable', 'exists:branches,id'],
        ], ['branch_id.required' => 'Managers and cashiers need a branch.']);
        if ($data['role'] === Role::Owner->value) {
            $data['branch_id'] = null;
        }

        return $data;
    }
}
