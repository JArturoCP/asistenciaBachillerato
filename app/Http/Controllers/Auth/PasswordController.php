<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function showInitial(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isParent() && $user->is_approved, 403);

        return $user->usesDefaultTutorPassword()
            ? view('auth.initial-password')
            : redirect()->route('parent.dashboard');
    }

    public function updateInitial(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isParent() && $request->user()->is_approved, 403);

        $validated = $request->validate([
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', Rule::notIn([Tutor::DEFAULT_PASSWORD]), 'confirmed',
                function (string $attribute, string $value, \Closure $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('La contraseña contiene caracteres no admitidos o supera el tamaño permitido.');
                    }
                },
            ],
        ], [
            'password.required' => 'Ingrese su nueva contraseña.',
            'password.string' => 'Ingrese una contraseña válida.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña no puede superar los 72 caracteres.',
            'password.not_in' => 'Elija una contraseña distinta de la predeterminada.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        $changed = DB::transaction(function () use ($request, $validated) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->isParent() && $user->is_approved, 403);
            if (!$user->usesDefaultTutorPassword()) {
                return false;
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
            ])->save();

            return true;
        });

        if ($changed) {
            $request->session()->forget('tutor_initial_password');
            $request->session()->regenerate();
        }

        return redirect()->route('parent.dashboard')->with('status', 'password-updated');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('status', 'password-updated');
    }
}
