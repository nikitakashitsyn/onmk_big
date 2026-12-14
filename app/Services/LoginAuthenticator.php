<?php

namespace App\Services;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginAuthenticator
{
    /**
     * Попытаться аутентифицировать пользователя по login или email (с учётом регистра и коллизий).
     */
    public function attempt(string $identifier, string $password, bool $remember = false): ?User
    {
        $trimmed = trim($identifier);
        if ($trimmed === '' || $password === '') {
            return null;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        $checkedIds = [];

        $candidateGroups = [
            User::query()
                ->whereNotNull('login')
                ->where('login', '!=', '')
                ->where('login', $trimmed)
                ->orderBy('id')
                ->get(),
            User::query()
                ->whereNotNull('login')
                ->where('login', '!=', '')
                ->whereRaw('LOWER(login) = ?', [$lower])
                ->orderBy('id')
                ->get(),
            User::query()
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->whereRaw('LOWER(email) = ?', [$lower])
                ->orderBy('id')
                ->get(),
        ];

        foreach ($candidateGroups as $candidates) {
            foreach ($candidates as $candidate) {
                if (isset($checkedIds[$candidate->id])) {
                    continue;
                }
                $checkedIds[$candidate->id] = true;

                $storedHash = (string) $candidate->password;
                if ($storedHash !== '' && Hash::check($password, $storedHash)) {
                    Auth::login($candidate, $remember);
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * Извлечь логин или email из запроса (поддерживает оба поля для совместимости).
     */
    public function resolveIdentifier(Request $request): string
    {
        $raw = $request->input('login');
        if (!is_string($raw) || trim($raw) === '') {
            $raw = $request->input('email', '');
        }

        return is_scalar($raw) ? trim((string) $raw) : '';
    }

    /**
     * Ключ ограничения частоты попыток входа (по нормализованному идентификатору и IP).
     */
    public function throttleKey(Request $request): string
    {
        return Str::lower($this->resolveIdentifier($request)) . '|' . $request->ip();
    }

    /**
     * Вернуть целевой URL по умолчанию для роли и статуса анкеты пользователя.
     */
    public function homeUrlForUser(?User $user): string
    {
        if ($user && $user->hasRole(User::ROLE_ADMIN)) {
            return route('admin');
        }
        if ($user && $user->hasRole(User::ROLE_DOC)) {
            return route('patients_list');
        }
        if ($user && $user->needsQuestionnaireRedirect()) {
            return route('welcome');
        }

        return RouteServiceProvider::HOME;
    }

    /**
     * Вернуть ролевой редирект после успешной аутентификации.
     */
    public function redirectForUser(?User $user): RedirectResponse
    {
        if ($user && $user->needsQuestionnaireRedirect()) {
            // Пациента с незаполненной анкетой всегда ведём на «Анкету», не на url.intended тренажёра.
            return redirect()->route('welcome');
        }

        return redirect()->intended($this->homeUrlForUser($user));
    }
}
