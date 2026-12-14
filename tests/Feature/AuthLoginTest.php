<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        RateLimiter::clear('test_rate_user|127.0.0.1');
        parent::tearDown();
    }

    public function test_login_page_uses_text_input_and_preserves_old_login_on_failure(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('type="text"', false);
        $response->assertSee('name="login"', false);
        $response->assertSee('placeholder="Логин или Email"', false);
        $response->assertDontSee('type="email"', false);

        $failResponse = $this->followingRedirects()->from('/login')->post('/login', [
            'login' => 'not_an_email_login',
            'password' => 'wrong-secret',
        ]);

        $failResponse->assertStatus(200);
        $failResponse->assertSee('Введен неверный логин или пароль', false);
        $failResponse->assertSee('value="not_an_email_login"', false);
        $this->assertGuest();
    }

    public function test_user_with_distinct_login_and_email_logs_in_via_both_and_resolves_cross_collision(): void
    {
        // Модель кейса id=1 (login='msucko_x@...', email='msucko1_x@...') и id=40 (email='msucko_x@...')
        $admin = User::create([
            'name' => 'Админ Коллизии',
            'login' => 'msucko_case@gmail.com',
            'email' => 'msucko1_case@gmail.com',
            'password' => Hash::make('AdminOrigPass!9'),
            'roles' => [User::ROLE_ADMIN],
        ]);

        $patient = User::create([
            'name' => 'Пациент Коллизии',
            'login' => '961999',
            'email' => 'msucko_case@gmail.com',
            'password' => Hash::make('PatientPass!7'),
            'roles' => [User::ROLE_USER],
        ]);

        // 1. Вход админа по login (не перехватывается email пациента)
        $resLogin = $this->post('/login', [
            'login' => 'msucko_case@gmail.com',
            'password' => 'AdminOrigPass!9',
        ]);
        $resLogin->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($admin);

        Auth::logout();

        // 2. Вход админа по email с пробелами и разным регистром
        $resEmail = $this->post('/login', [
            'login' => '  MSUCKO1_CASE@GMAIL.COM  ',
            'password' => 'AdminOrigPass!9',
        ]);
        $resEmail->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($admin);

        Auth::logout();

        // 3. Вход пациента по его email (совпадающему с login админа), с его собственным паролем (анкета ещё не заполнена -> на анкету)
        $resPatient = $this->post('/login', [
            'login' => 'MSUCKO_CASE@GMAIL.COM',
            'password' => 'PatientPass!7',
        ]);
        $resPatient->assertRedirect(route('welcome'));
        $this->assertAuthenticatedAs($patient);
    }

    public function test_six_digit_login_user_and_doctor_can_authenticate_without_at_sign(): void
    {
        $patient = User::create([
            'name' => 'Пациент 6 цифр',
            'login' => '562298',
            'email' => null,
            'password' => Hash::make('DigitPass123'),
            'roles' => [User::ROLE_USER],
            'jsonData' => ['results' => [1, 1, 1, 1, 1, 1]],
        ]);

        $this->post('/login', [
            'login' => '562298',
            'password' => 'DigitPass123',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($patient);

        Auth::logout();

        $doctor = User::create([
            'name' => 'Доктор 6 цифр',
            'login' => '562299',
            'email' => 'doc562299@example.com',
            'password' => Hash::make('DocPass123'),
            'roles' => [User::ROLE_DOC],
        ]);

        $this->post('/login', [
            'login' => ' 562299 ',
            'password' => 'DocPass123',
        ])->assertRedirect(route('patients_list'));
        $this->assertAuthenticatedAs($doctor);
    }

    public function test_admin_with_null_email_authenticates_and_accesses_run_test_and_preview_378(): void
    {
        $adminEmailLogin = User::create([
            'name' => null,
            'login' => 'mdv_test@mail.ru',
            'email' => null,
            'password' => Hash::make('AdminMdvPass!'),
            'roles' => [User::ROLE_ADMIN],
        ]);

        $this->post('/login', [
            'login' => 'MDV_TEST@MAIL.RU',
            'password' => 'AdminMdvPass!',
        ])->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($adminEmailLogin);

        $this->get(route('runTest', 378))->assertStatus(200);
        $this->get(route('doctor.preview-test', 378))->assertStatus(200);

        Auth::logout();

        $adminNumericLogin = User::create([
            'name' => null,
            'login' => '603099',
            'email' => null,
            'password' => Hash::make('AdminNumPass!'),
            'roles' => [User::ROLE_ADMIN],
        ]);

        $this->post('/login', [
            'login' => '603099',
            'password' => 'AdminNumPass!',
        ])->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($adminNumericLogin);

        $this->get(route('runTest', 378))->assertStatus(200);
        $this->get(route('doctor.preview-test', 378))->assertStatus(200);
    }

    public function test_invalid_password_fails_and_rate_limiter_uses_normalized_throttle_key(): void
    {
        $user = User::create([
            'name' => 'Rate Limit User',
            'login' => 'test_rate_user',
            'email' => null,
            'password' => Hash::make('ValidPass!'),
            'roles' => [User::ROLE_USER],
        ]);

        for ($i = 0; $i < 5; $i++) {
            $resp = $this->from('/login')->post('/login', [
                'login' => $i % 2 === 0 ? 'test_rate_user' : '  TEST_RATE_USER ',
                'password' => 'bad-pass',
            ]);
            $resp->assertSessionHasErrors('login');
            $this->assertGuest();
        }

        $throttled = $this->from('/login')->post('/login', [
            'login' => 'test_rate_user',
            'password' => 'ValidPass!',
        ]);
        $throttled->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_local_id1_admin_record_is_well_formed_bcrypt(): void
    {
        $id1 = DB::table('users')->where('id', 1)->first();
        $this->assertNotNull($id1);
        $this->assertSame('msucko@gmail.com', $id1->login);
        $this->assertSame('msucko1@gmail.com', $id1->email);
        $this->assertStringContainsString(User::ROLE_ADMIN, (string) $id1->roles);
        $this->assertMatchesRegularExpression('/^\$2y\$10\$.{53}$/', (string) $id1->password);
        $this->assertFalse(Hash::needsRehash((string) $id1->password, ['rounds' => 10]));
    }

    public function test_users_export_and_import_preserve_hashes_and_protect_existing_results(): void
    {
        $exportPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'onmk_users_export_test_' . uniqid() . '.json';

        $origHash = Hash::make('OriginalUserPass!42');
        $origSha8 = substr(hash('sha256', $origHash), 0, 8);

        $missingUser = User::create([
            'name' => 'Экспорт Импорт Новый',
            'login' => 'exp_new_9911',
            'email' => 'exp_new_9911@example.com',
            'password' => $origHash,
            'roles' => [User::ROLE_ADMIN],
            'jsonData' => ['results' => [1, 2, 3]],
        ]);

        $existingHash = Hash::make('NewServerHash!88');
        $existingUser = User::create([
            'name' => 'Существующий Пациент',
            'login' => 'exp_exist_9912',
            'email' => 'exp_exist_9912@example.com',
            'password' => $existingHash,
            'roles' => [User::ROLE_USER],
            'jsonData' => ['results' => [5, 5, 5]],
        ]);

        $exam = Exam::create([
            'user_id' => $existingUser->id,
            'test_pack_id' => 1,
            'status' => 'ended',
        ]);

        try {
            $exitExport = Artisan::call('users:export', [
                '--path' => $exportPath,
                '--id' => [$missingUser->id, $existingUser->id],
            ]);
            $exportOut = Artisan::output();

            $this->assertSame(0, $exitExport);
            $this->assertFileExists($exportPath);
            $this->assertStringContainsString($origSha8, $exportOut);
            $this->assertStringNotContainsString('$2y$', $exportOut);

            // Удаляем первого (симуляция отсутствия на удалённом сервере) и меняем пароль/результаты второго на "удалённом"
            DB::table('users')->where('id', $missingUser->id)->delete();
            $localNewHash = Hash::make('DifferentLocalPass!11');
            DB::table('users')->where('id', $existingUser->id)->update([
                'password' => $localNewHash,
                'jsonData' => json_encode(['results' => [6, 6, 6]]),
            ]);

            // 1. --dry-run не создаёт и не меняет записи
            $this->assertSame(0, Artisan::call('users:import', [
                '--path' => $exportPath,
                '--dry-run' => true,
            ]));
            $this->assertNull(DB::table('users')->where('login', 'exp_new_9911')->first());

            // 2. Обычный импорт создаёт недостающего с оригинальным bcrypt-хэшем, но НЕ затирает пароль/результаты существующего
            $this->assertSame(0, Artisan::call('users:import', [
                '--path' => $exportPath,
            ]));
            $importOut = Artisan::output();
            $this->assertStringNotContainsString('$2y$', $importOut);

            $restored = DB::table('users')->where('login', 'exp_new_9911')->first();
            $this->assertNotNull($restored);
            $this->assertSame($origHash, $restored->password);

            $untouched = DB::table('users')->where('id', $existingUser->id)->first();
            $this->assertSame($localNewHash, $untouched->password);
            $this->assertSame('{"results":[6,6,6]}', str_replace(' ', '', (string) $untouched->jsonData));
            $this->assertTrue(Exam::where('id', $exam->id)->where('user_id', $existingUser->id)->exists());

            // Проверяем, что восстановленный аккаунт логинится со своим оригинальным паролем без повторного хэширования
            $this->post('/login', [
                'login' => 'exp_new_9911',
                'password' => 'OriginalUserPass!42',
            ])->assertRedirect(route('admin'));
            Auth::logout();

            // 3. Импорт с --update-existing-passwords обновляет только хэш существующего, сохраняя jsonData и exams
            $this->assertSame(0, Artisan::call('users:import', [
                '--path' => $exportPath,
                '--update-existing-passwords' => true,
            ]));
            $updatedExisting = DB::table('users')->where('id', $existingUser->id)->first();
            $this->assertSame($existingHash, $updatedExisting->password);
            $this->assertSame('{"results":[6,6,6]}', str_replace(' ', '', (string) $updatedExisting->jsonData));
            $this->assertTrue(Exam::where('id', $exam->id)->where('user_id', $existingUser->id)->exists());

            // 4. Повторный запуск полностью идемпотентен
            $this->assertSame(0, Artisan::call('users:import', [
                '--path' => $exportPath,
                '--update-existing-passwords' => true,
            ]));
            $this->assertStringContainsString('Новых к созданию: 0 | Обновлений: 0', Artisan::output());
        } finally {
            if (is_file($exportPath)) {
                @unlink($exportPath);
            }
        }
    }
}
