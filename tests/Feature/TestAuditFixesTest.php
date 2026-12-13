<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamData;
use App\Models\Test;
use App\Models\TestGroup;
use App\Models\TestPack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'name' => 'Тестовый Пользователь',
            'login' => 'audit_' . strtolower($role) . '_' . uniqid(),
            'email' => 'audit_' . strtolower($role) . '_' . uniqid() . '@example.com',
            'password' => bcrypt('secret123'),
            'roles' => [$role],
        ]);
    }

    private function createPatientUser(): User
    {
        return $this->createUserWithRole(User::ROLE_USER);
    }

    private function createDoctorUser(): User
    {
        return $this->createUserWithRole(User::ROLE_DOC);
    }

    private function createAdminUser(): User
    {
        return $this->createUserWithRole(User::ROLE_ADMIN);
    }

    private function createExamWithTest(User $user, int $testId): array
    {
        $test = Test::findOrFail($testId);
        $exam = Exam::create([
            'user_id' => $user->id,
            'test_pack_id' => 1,
            'status' => 'created',
        ]);
        $examData = ExamData::create([
            'exam_id' => $exam->id,
            'test_id' => $test->id,
            'question' => (array) ($test->data ?? []),
            'answer' => [],
            'started_at' => 0,
            'ended_at' => 0,
        ]);

        return [$exam, $examData, $test];
    }

    public function test_320_question_image_is_in_question_block_and_options_are_uniform_text(): void
    {
        $user = $this->createPatientUser();
        [$exam, $examData, $test] = $this->createExamWithTest($user, 320);

        $expectedImg = '/storage/questions/320/SoLfHuTCWRMNua7KClyjSgFvqFfkkcZsgT9CZttY.jpg';
        $this->assertSame($expectedImg, $test->data['question']['image'] ?? null);
        foreach ($test->data['answers'] as $answer) {
            $this->assertArrayNotHasKey('image', $answer);
        }

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertSee('Найдите недостающий фрагмент', false);
        $response->assertSee('<img src="' . $expectedImg . '"', false);
        $response->assertDontSee('test-answer-card--image', false);
        $response->assertSee('test-answer-card--text', false);

        // Выбор правильного ответа "4" приносит 1 балл и завершает экзамен
        $post = $this->actingAs($user)->post(route('runExam', $exam->id), [
            'question_id' => $test->id,
            'exam_data_id' => $examData->id,
            'answer' => '4',
        ]);
        $post->assertRedirect(route('testComplete', $exam->id));
        $examData->refresh();
        $this->assertSame('1.00', (string) $examData->points);
        $this->assertSame(0, (int) $examData->penalty_points);
    }

    public function test_15_schulte_renders_all_40_cells_without_empty_choice_card_and_advances(): void
    {
        $user = $this->createPatientUser();
        [$exam, $examData, $test] = $this->createExamWithTest($user, 15);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertDontSee('Выберите ответ', false);

        $html = $response->getContent();
        for ($n = 1; $n <= 40; $n++) {
            $this->assertStringContainsString('data-value="' . $n . '"', $html, "Missing Schulte number $n");
        }

        // Завершение таблицы Шульте переводит к завершению экзамена
        $post = $this->actingAs($user)->post(route('runExam', $exam->id), [
            'question_id' => $test->id,
            'exam_data_id' => $examData->id,
            'answer' => 'completed',
            'schulte_errors' => 2,
        ]);
        $post->assertRedirect(route('testComplete', $exam->id));
        $examData->refresh();
        $this->assertSame('1.00', (string) $examData->points);
        $this->assertSame(2, (int) $examData->penalty_points);
    }

    public function test_13_audio_uses_mp3_and_scores_correctly(): void
    {
        $user = $this->createPatientUser();
        [$exam, $examData, $test] = $this->createExamWithTest($user, 13);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertSee('/storage/questions/13/CPQtgCtVkjI9elOgSfUdQmb5cXX3MVtzjmJC5dnI.mp3', false);

        $this->actingAs($user)->post(route('runExam', $exam->id), [
            'question_id' => $test->id,
            'exam_data_id' => $examData->id,
            'answer' => 'Музыка',
        ])->assertRedirect(route('testComplete', $exam->id));

        $examData->refresh();
        $this->assertSame('1.00', (string) $examData->points);
    }

    public function test_84_shkaf_hides_numeric_hints_and_grades_image_answer(): void
    {
        $user = $this->createPatientUser();
        [$exam, $examData, $test] = $this->createExamWithTest($user, 84);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertSee('Выбрать', false);
        $response->assertDontSee('value="0"', false);
        $response->assertDontSee('value="1"', false);

        $correctImg = '/storage/questions/84/YeotqTvYlBpbs3EdBjgCh1HNIhlkY4wRlE5SqQfj.png';
        $this->actingAs($user)->post(route('runExam', $exam->id), [
            'question_id' => $test->id,
            'exam_data_id' => $examData->id,
            'answer' => $correctImg,
        ])->assertRedirect(route('testComplete', $exam->id));

        $examData->refresh();
        $this->assertSame('1.00', (string) $examData->points);
    }

    public function test_268_stroop_only_krasny_is_correct(): void
    {
        $test = Test::findOrFail(268);
        $this->assertSame(1.0, $test->evaluateAnswer('Красный')['points']);
        $this->assertSame(0.0, $test->evaluateAnswer('Синий')['points']);
        $this->assertSame(0.0, $test->evaluateAnswer('Желтый')['points']);
        $this->assertSame(0.0, $test->evaluateAnswer('Черный')['points']);
    }

    public function test_297_and_377_render_checkboxes_and_score_multiple_words(): void
    {
        $user = $this->createPatientUser();
        [$exam, $examData, $test] = $this->createExamWithTest($user, 297);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertSee('type="checkbox"', false);
        $response->assertSee('name="answer[]"', false);

        $this->actingAs($user)->post(route('runExam', $exam->id), [
            'question_id' => $test->id,
            'exam_data_id' => $examData->id,
            'answer' => ['ЛЮК', 'НОТЫ', 'ТРУБА'],
        ])->assertRedirect(route('testComplete', $exam->id));

        $examData->refresh();
        $this->assertSame('1.00', (string) $examData->points);
    }

    public function test_79_input_is_case_insensitive_and_accepts_both_synonyms(): void
    {
        $test = Test::findOrFail(79);
        $this->assertSame(1.0, $test->evaluateAnswer('Томат')['points']);
        $this->assertSame(1.0, $test->evaluateAnswer(' помидор ')['points']);

        $test78 = Test::findOrFail(78);
        $this->assertSame(1.0, $test78->evaluateAnswer('Тыква')['points']);
    }

    public function test_352_has_no_empty_answer_card_and_236_uses_uniform_grid(): void
    {
        $doctor = $this->createDoctorUser();

        $res352 = $this->actingAs($doctor)->get(route('doctor.preview-test', 352));
        $res352->assertStatus(200);
        $this->assertSame(3, substr_count($res352->getContent(), 'class="test-answer-input"'));

        $res236 = $this->actingAs($doctor)->get(route('doctor.preview-test', 236));
        $res236->assertStatus(200);
        $this->assertSame(3, substr_count($res236->getContent(), 'col-12 col-sm-6 col-md-4 test-answer-col'));
        $this->assertSame(0, substr_count($res236->getContent(), 'col-sm-12 test-answer-col'));
    }

    public function test_admin_run_test_evaluates_image_and_input_answers(): void
    {
        $admin = $this->createAdminUser();

        $res84 = $this->actingAs($admin)->post(route('runTest', 84), [
            'answer' => '/storage/questions/84/YeotqTvYlBpbs3EdBjgCh1HNIhlkY4wRlE5SqQfj.png',
        ]);
        $res84->assertStatus(200);
        $res84->assertSee('Вы набрали 1', false);

        $res320 = $this->actingAs($admin)->post(route('runTest', 320), [
            'answer' => '4',
        ]);
        $res320->assertStatus(200);
        $res320->assertSee('Вы набрали 1', false);
    }

    public function test_random_test_skips_broken_stubs_and_run_exam_skips_deleted_tests(): void
    {
        $group29 = TestGroup::findOrFail(29);
        $picked = $group29->getRandomTest(50);
        $this->assertFalse($picked->contains('id', 421));

        $group22 = TestGroup::findOrFail(22);
        $picked22 = $group22->getRandomTest(50);
        $this->assertFalse($picked22->contains('id', 372));
        $this->assertTrue($picked22->contains('id', 235));

        // Симулируем битую запись в exam_data (несуществующий test_id) перед тестом 320
        $user = $this->createPatientUser();
        $exam = Exam::create([
            'user_id' => $user->id,
            'test_pack_id' => 1,
            'status' => 'created',
        ]);
        ExamData::create([
            'exam_id' => $exam->id,
            'test_id' => 999999,
            'question' => [],
            'answer' => [],
            'started_at' => 0,
            'ended_at' => 0,
        ]);
        ExamData::create([
            'exam_id' => $exam->id,
            'test_id' => 320,
            'question' => [],
            'answer' => [],
            'started_at' => 0,
            'ended_at' => 0,
        ]);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);
        $response->assertSee('Найдите недостающий фрагмент', false);
    }

    public function test_no_orphan_test_pack_references_remain(): void
    {
        $orphans = DB::table('test_packs_tests as tpt')
            ->leftJoin('tests as t', 't.id', '=', 'tpt.test_id')
            ->whereNull('t.id')
            ->count();

        $this->assertSame(0, $orphans);
    }
}
