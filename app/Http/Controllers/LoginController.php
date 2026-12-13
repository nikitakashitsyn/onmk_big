<?php

namespace App\Http\Controllers;

use App\Services\LoginAuthenticator;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    /**
     * Обработка входа по login или email в одном поле формы.
     */
    public function authenticate(Request $request, LoginAuthenticator $authenticator)
    {
        $identifier = $authenticator->resolveIdentifier($request);
        if ($identifier !== '') {
            $request->merge(['login' => $identifier]);
        }

        $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'Введите логин или email',
            'password.required' => 'Введите пароль',
        ]);

        $throttleKey = $authenticator->throttleKey($request);
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            event(new Lockout($request));
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ]);
        }

        $password = (string) $request->input('password', '');
        $remember = $request->boolean('remember');

        $user = $authenticator->attempt($identifier, $password, $remember);
        if ($user !== null) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return $authenticator->redirectForUser($user);
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        return back()
            ->withInput($request->only('login', 'remember'))
            ->withErrors([
                'login' => 'Введен неверный логин или пароль',
            ]);
    }
}
