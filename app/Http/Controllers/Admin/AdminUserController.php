<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['admin', 'customer'])],
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('admin.users.index')
                ->withErrors($validator);
        }

        $filters = $validator->validated();

        $users = User::query()
            ->withCount('orders')
            ->when(!empty($filters['search']), function ($query) use ($filters) {

                $search = trim($filters['search']);

                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(!empty($filters['role']), function ($query) use ($filters) {
                $query->where('role', $filters['role']);
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        if ($users->isEmpty() && $users->total() > 0) {
            return redirect()->to($users->url($users->lastPage()));
        }

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $user->loadCount('orders');

        return view('admin.users.show', compact('user'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge([
                'email' => strtolower(trim($email)),
            ]);
        }

        $passwordMinimum = $request->input('role') === 'admin' ? 12 : 8;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'role' => [
                'required',
                Rule::in(['admin', 'customer']),
            ],
            'password' => [
                'nullable',
                'string',
                'min:' . $passwordMinimum,
                function ($attribute, $value, $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('The password may not exceed 72 bytes.');
                    }
                },
                'confirmed',
            ],
        ]);

        // Prevent removing admin role from your own account.
        if ($user->is(Auth::user()) && $validated['role'] !== 'admin') {
            return back()->withInput()->withErrors(['role' => 'You cannot remove the administrator role from your own account.',]);
        }

        if (
            $user->role !== 'admin' &&
            $validated['role'] === 'admin' &&
            blank($validated['password'] ?? null)
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'password' => 'Set a new administrator password of at least 12 characters before promoting this user.',
                ]);
        }

        // Always keep at least one administrator.
        if (
            $user->role === 'admin' &&
            $validated['role'] === 'customer' &&
            User::where('role', 'admin')->count() <= 1
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'role' => 'The system must have at least one administrator',
                ]);
        }

        // Do not overwrite the current password with an empty value.
        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $result = DB::transaction(function () use ($user, $validated) {

            // Lock all administrator records before checking their count.
            $admins = User::where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Reload and lock the user being updated.
            $lockedUser = User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Prevent removing the final administrator.
            if (
                $lockedUser->role === 'admin' &&
                $validated['role'] === 'customer' &&
                $admins->count() <= 1
            ) {
                return 'last_admin';
            }

            return $lockedUser->update($validated)
                ? 'success'
                : 'failed';
        });

        if ($result === 'last_admin') {
            return back()
                ->withInput()
                ->withErrors([
                    'role' => 'The system must have at least one administrator',
                ]);
        }

        if ($result === 'failed') {
            return back()
                ->withInput()
                ->with('error', 'Unable to update user. Please try again.');
        }

        return redirect()
            ->route('admin.users.show', $user)
            ->with('success', 'User updated successfully');
    }

    public function destroy(User $user)
    {
        // Prevent deleting yourself.
        if ($user->is(Auth::user())) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'You cannot delete your own account');
        }

        $result = DB::transaction(function () use ($user) {

            // Lock all administrator records before checking their count.
            $admins = User::where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Reload and lock the user being deleted.
            $lockedUser = User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Prevent deleting the final administrator.
            if (
                $lockedUser->role === 'admin' &&
                $admins->count() <= 1
            ) {
                return 'last_admin';
            }

            // Preserve users that already have order history.
            if ($lockedUser->orders()->exists()) {
                return 'has_orders';
            }

            return $lockedUser->delete()
                ? 'success'
                : 'failed';
        });

        if ($result === 'last_admin') {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'The last administrator cannot be deleted');
        }

        if ($result === 'has_orders') {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'This user cannot be deleted because they have existing orders');
        }

        if ($result === 'failed') {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'Unable to delete user. Please try again.');
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User deleted successfully');
    }
}