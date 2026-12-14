<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\TestPack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PatientFirstVisitRedirectTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role, array $overrides = []): User
    {
        $unique = uniqid('', true);

        return User::create(array_merge([
            'name' => 'Тестовый ' . $role,
            'login' => 'fv_' . strtolower($role) . '_' . str_replace('.', '', $unique),
            'email' => 'fv_' . strtolower($role) . '_' . str_replace('.', '', $unique) . '@example.com',
            'password' => Hash::make('SecretPass!1'),
            'roles' => [$role],
        ], $overrides));
    }

    public function test_new_patient_after_registration_is_redirected_to_questionnaire_without_loop(): void
    {
        $sixDigits = (string) random_int(800000, 899999);
        while (User::where('login', $sixDigits)->exists()) {
            $sixDigits = (string) random_int(800000, 899999);
        }

        $response = $this->post('/register/user', [
            'login' => $sixDigits,
            'password' => 'SecretPass!1',
            'password_confirmation' => 'SecretPass!1',
            'mail' => '',
        ]);

        $response->assertRedirect(route('welcome'));
        $this->assertAuthenticated();

        $user = Auth::user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->isPatient());
        $this->assertFalse($user->hasCompletedQuestionnaire());

        // Страница анкеты открывается напрямую без цикла редиректов.
        $welcomeResponse = $this->get(route('welcome'));
        $welcomeResponse->assertStatus(200);
        $welcomeResponse->assertSee('Входное тестирование', false);
    }

    public function test_new_doctor_after_registration_is_not_redirected_to_questionnaire(): void
    {
        $email = 'fv_doc_reg_' . uniqid() . '@example.com';

        $response = $this->post('/register/doc', [
            'name' => 'Иванов Доктор Тестович',
            'mail' => $email,
            'password' => 'SecretPass!1',
            'password_confirmation' => 'SecretPass!1',
        ]);

        $response->assertRedirect(route('patients_list'));
        $this->assertAuthenticated();
        $this->get(route('patients_list'))->assertStatus(200);
    }

    public function test_patient_with_unfilled_questionnaire_is_redirected_on_login_and_home_and_trainer_routes(): void
    {
        $patient = $this->makeUser(User::ROLE_USER, ['jsonData' => null]);

        // Даже если в сессии остался url.intended на главную, первый вход ведёт на анкету.
        $loginResponse = $this->withSession(['url.intended' => url('/')])->post('/login', [
            'login' => $patient->login,
            'password' => 'SecretPass!1',
        ]);
        $loginResponse->assertRedirect(route('welcome'));
        $this->assertAuthenticatedAs($patient);

        // Открытие главной и маршрута запуска тренажёра перенаправляет на анкету.
        $this->get(route('home'))->assertRedirect(route('welcome'));
        $this->get(route('home', ['view' => 'user']))->assertRedirect(route('welcome'));

        $exercise = Exercise::active()->first() ?? Exercise::create([
            'name' => 'Тестовый тренажёр для проверки редиректа',
            'visible' => true,
        ]);
        $this->get(route('exercise.run', $exercise->id))->assertRedirect(route('welcome'));

        $pack = TestPack::first() ?? TestPack::create([
            'name' => 'Тестовый пакет для проверки редиректа',
        ]);
        $this->get(route('test-pack.run', $pack->id))->assertRedirect(route('welcome'));

        // Уже авторизованный пациент при переходе на guest-маршрут тоже не попадает на тренажёр.
        $this->get(route('auth.register'))->assertRedirect(route('welcome'));

        // Маршруты анкеты доступны без цикла редиректов.
        $this->get(route('welcome'))->assertStatus(200);
        $this->get(route('welcome.second'))->assertStatus(200);
    }

    public function test_completing_both_questionnaire_steps_unlocks_trainer_on_home_and_subsequent_logins(): void
    {
        $patient = $this->makeUser(User::ROLE_USER, ['jsonData' => null]);

        // Шаг 1 анкеты: сохраняем профиль и опекуна -> переходим на шаг 2, но тренажёр ещё закрыт.
        $step1Response = $this->actingAs($patient)->post(route('welcome.store_first'), [
            'profile' => [
                'sex' => '1',
                'age' => '55',
                'reason' => ['Восстановление после ОНМК (инсульта)'],
                'workout_per_week' => '1',
                'how' => 'Самостоятельно',
                'insult' => 'Ишемический',
                'demension_type' => '',
                'reabilitation' => '1',
            ],
            'has_caregiver' => '0',
        ]);
        $step1Response->assertRedirect(route('welcome.second'));

        $patient->refresh();
        $this->assertFalse($patient->hasCompletedQuestionnaire());
        $this->actingAs($patient)->get(route('home'))->assertRedirect(route('welcome'));

        // Шаг 2 анкеты: сохраняем жалобы -> выставляются results и флаг завершения анкеты, переход на главную.
        $this->actingAs($patient)->get(route('welcome.second'))->assertStatus(200);

        $step2Response = $this->actingAs($patient)->post(route('welcome.store_second'), [
            'assign' => [
                0 => '1',
                1 => '2',
                2 => '0',
                3 => '1',
                4 => '0',
                5 => '0',
            ],
        ]);
        $step2Response->assertRedirect('/');

        $patient->refresh();
        $this->assertTrue($patient->hasCompletedQuestionnaire());
        $this->assertFalse($patient->needsQuestionnaireRedirect());
        $this->assertTrue($patient->jsonData['questionnaire_completed'] ?? false);
        $this->assertNotEmpty($patient->jsonData['questionnaire_completed_at'] ?? null);
        $this->assertNotEmpty($patient->jsonData['results'] ?? null);

        // Теперь главная страница открывает тренажёр в обычном режиме, а сама анкета остаётся доступной для редактирования.
        $homeResponse = $this->actingAs($patient)->get(route('home'));
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('Запустить тренажер', false);
        $this->actingAs($patient)->get(route('welcome'))->assertStatus(200);

        // Повторный вход также ведёт на тренажёр.
        Auth::logout();
        $this->post('/login', [
            'login' => $patient->login,
            'password' => 'SecretPass!1',
        ])->assertRedirect(route('home'));
    }

    public function test_existing_patient_with_legacy_results_without_new_flag_is_not_redirected_to_questionnaire(): void
    {
        // Имитация существующего пациента в БД, который заполнил анкету до появления questionnaire_completed.
        $legacyPatient = $this->makeUser(User::ROLE_USER, [
            'jsonData' => [
                'initial_data' => [
                    'sex' => '2',
                    'age' => '62',
                ],
                'results' => [
                    '0' => 2,
                    '1' => 3,
                    '2' => 2,
                    '3' => 1,
                    '4' => 2,
                    '5' => 1,
                ],
            ],
        ]);

        $this->assertTrue($legacyPatient->hasCompletedQuestionnaire());
        $this->assertFalse($legacyPatient->needsQuestionnaireRedirect());

        $this->post('/login', [
            'login' => $legacyPatient->login,
            'password' => 'SecretPass!1',
        ])->assertRedirect(route('home'));

        $this->get(route('home'))->assertStatus(200);
    }

    public function test_doctor_and_admin_are_never_redirected_to_patient_questionnaire(): void
    {
        $doctor = $this->makeUser(User::ROLE_DOC, ['jsonData' => null]);
        $admin = $this->makeUser(User::ROLE_ADMIN, ['jsonData' => null]);

        // Врач при входе и на главной попадает в список пациентов.
        $this->post('/login', [
            'login' => $doctor->login,
            'password' => 'SecretPass!1',
        ])->assertRedirect(route('patients_list'));
        $this->get(route('home'))->assertRedirect(route('patients_list'));
        $this->get(route('patients_list'))->assertStatus(200);

        Auth::logout();

        // Администратор при входе и на главной попадает в админку, а ?view=user открывает пользовательский вид.
        $this->post('/login', [
            'login' => $admin->login,
            'password' => 'SecretPass!1',
        ])->assertRedirect(route('admin'));
        $this->get(route('home'))->assertRedirect(route('admin'));
        $this->get(route('home', ['view' => 'user']))->assertStatus(200);
        $this->get(route('admin'))->assertStatus(200);
    }

    public function test_logout_works_correctly_for_patient_with_unfilled_questionnaire(): void
    {
        $patient = $this->makeUser(User::ROLE_USER, ['jsonData' => null]);

        $this->actingAs($patient);
        $this->get(route('welcome'))->assertStatus(200);

        $logoutResponse = $this->post(route('logout'));
        $logoutResponse->assertRedirect('/');
        $this->assertGuest();

        // После выхода гость видит стартовую страницу без редиректа на анкету.
        $guestHome = $this->get('/');
        $guestHome->assertStatus(200);
        $guestHome->assertSee('необходимо авторизоваться', false);
    }
}
