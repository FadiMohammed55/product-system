<?php

namespace App\\Http\\Controllers;

use App\\Models\\User;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\View\\View;

class AdminBootstrapController extends Controller
{
    public function authorize(Request $request): RedirectResponse
    {
        $token = (string) config('app.admin_bootstrap_token');
        $providedToken = (string) $request->query('key');

        abort_if(
            $token === '' ||
            User::where('role', 'admin')->exists() ||
            !hash_equals($token, $providedToken),
            404
        );

        $request->session()->put('admin_bootstrap_authorized', true);

        return redirect()->route('admin-bootstrap.form');
    }

    public function show(Request $request): View
    {
        $this->ensureAuthorized($request);

        return view('auth.admin-bootstrap');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureAuthorized($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);

        User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => 'admin',
        ]);

        $request->session()->forget('admin_bootstrap_authorized');

        return redirect('/login')->with(
            'status',
            'تم إنشاء حساب المسؤول بنجاح. يمكنك تسجيل الدخول الآن.'
        );
    }

    private function ensureAuthorized(Request $request): void
    {
        abort_unless(
            $request->session()->get('admin_bootstrap_authorized') === true &&
            !User::where('role', 'admin')->exists(),
            404
        );
    }
}
