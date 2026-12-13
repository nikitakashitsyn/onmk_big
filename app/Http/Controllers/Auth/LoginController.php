<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\LoginAuthenticator;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function username(): string
    {
        return 'login';
    }

    protected function validateLogin(Request $request): void
    {
        $authenticator = app(LoginAuthenticator::class);
        $identifier = $authenticator->resolveIdentifier($request);
        if ($identifier !== '' && !$request->filled('login')) {
            $request->merge(['login' => $identifier]);
        }

        $request->validate([
            $this->username() => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);
    }

    protected function attemptLogin(Request $request): bool
    {
        $authenticator = app(LoginAuthenticator::class);
        $identifier = $authenticator->resolveIdentifier($request);

        return $authenticator->attempt(
            $identifier,
            (string) $request->input('password', ''),
            $request->boolean('remember')
        ) !== null;
    }

    protected function throttleKey(Request $request): string
    {
        return app(LoginAuthenticator::class)->throttleKey($request);
    }

    protected function authenticated(Request $request, $user)
    {
        return app(LoginAuthenticator::class)->redirectForUser($user);
    }
}
