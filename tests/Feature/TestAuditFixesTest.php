<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamData;
use App\Models\Test;
use App\Models\TestGroup;
use App\Models\TestPack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function test_auditory_memory_tests_hide_words_from_screen_and_preserve_tts_audio(): void
    {
        $auditoryTestIds = [
            297, 298, 299, 300, 301, 302, 303, 304, 305, 306,
            373, 376, 377, 378, 379, 380, 381, 382, 383,
            374, 384, 397, 398, 399, 400, 401, 402, 403, 420, 425, 428, 430,
        ];

        $shortInstruction = 'Послушайте слова. Запомните их и найдите затем в списке.';
        $tenWordsInstruction = 'Сейчас прозвучат 10 слов. Послушайте внимательно. После сигнала слова, которые запомнили, найдите в списке и отметьте в любом порядке.';

        $tests = Test::whereIn('id', $auditoryTestIds)->orderBy('id')->get();
        $this->assertCount(32, $tests);

        foreach ($tests as $test) {
            $expectedInstruction = ((int) $test->group_id === 30) ? $tenWordsInstruction : $shortInstruction;
            $screenText = $test->data['question']['text'] ?? '';
            $ttsText = $test->data['question']['tts_text'] ?? '';

            $this->assertSame($expectedInstruction, $screenText, "Test #{$test->id} leaked words in question.text");
            $this->assertStringStartsWith($expectedInstruction, $ttsText, "Test #{$test->id} lost instruction in question.tts_text");
            $this->assertSame($ttsText, $test->getQuestionTtsText());

            if ((int) $test->id === 384) {
                $this->assertStringContainsString('грач', $ttsText);
                $this->assertStringNotContainsString('грая', $ttsText);
            }

            $spokenWordsTail = trim(mb_substr($ttsText, mb_strlen($expectedInstruction, 'UTF-8'), null, 'UTF-8'));
            $this->assertNotSame('', $spokenWordsTail, "Test #{$test->id} tts_text has no words after instruction");

            $matchedCorrectWords = 0;
            foreach (($test->data['answers'] ?? []) as $answer) {
                if ((float) str_replace(',', '.', (string) ($answer['mark'] ?? 0)) > 0) {
                    $word = trim((string) ($answer['text'] ?? ''));
                    if ($word !== '' && mb_stripos($spokenWordsTail, $word, 0, 'UTF-8') !== false) {
                        $matchedCorrectWords++;
                    }
                }
            }
            $this->assertGreaterThan(0, $matchedCorrectWords, "Test #{$test->id} has no target words in tts_text tail");

            $audioPath = $test->questionAudioPath();
            $this->assertTrue(
                Storage::disk('public')->exists($audioPath),
                "TTS .ogg missing for Test #{$test->id} at {$audioPath}"
            );
            $this->assertGreaterThan(
                1000,
                Storage::disk('public')->size($audioPath),
                "TTS .ogg looks empty/corrupt for Test #{$test->id} at {$audioPath}"
            );
            $this->assertSame('/storage/' . $audioPath, $test->getQuestionAudioUrl());
        }
    }

    public function test_auditory_memory_views_hide_words_and_render_tts_audio(): void
    {
        $auditoryTestIds = [
            297, 298, 299, 300, 301, 302, 303, 304, 305, 306,
            373, 376, 377, 378, 379, 380, 381, 382, 383,
            374, 384, 397, 398, 399, 400, 401, 402, 403, 420, 425, 428, 430,
        ];

        $user = $this->createPatientUser();

        foreach ($auditoryTestIds as $testId) {
            [$exam, $examData, $test] = $this->createExamWithTest($user, $testId);

            $response = $this->actingAs($user)->get(route('runExam', $exam->id));
            $response->assertStatus(200);

            $html = $response->getContent();
            $expectedAudioUrl = $test->getQuestionAudioUrl();
            $this->assertNotNull($expectedAudioUrl, "Expected existing .ogg URL for Test #{$testId}");
            $response->assertSee('id="playQuestion"', false);
            $response->assertSee('data-path="' . $expectedAudioUrl . '"', false);
            $response->assertSee('data-tts-source="audio"', false);
            $response->assertSee('data-tts-lang="ru-RU"', false);

            $this->assertSame(1, preg_match('/<div class="test-question-prompt">\s*<p>(.*?)<\/p>\s*<\/div>/su', $html, $promptMatches));
            $promptText = trim(html_entity_decode(strip_tags($promptMatches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $this->assertSame($test->data['question']['text'], $promptText);

            $correctWords = $test->validAnswersCollection()
                ->filter(fn ($ans) => (float) str_replace(',', '.', (string) ($ans['mark'] ?? 0)) > 0)
                ->pluck('text')
                ->map(fn ($w) => trim((string) $w))
                ->filter(fn ($w) => $w !== '')
                ->values()
                ->all();

            $this->assertNotEmpty($correctWords);
            foreach ($correctWords as $word) {
                $this->assertFalse(
                    (bool) preg_match('/(?<!\p{L})' . preg_quote($word, '/') . '(?!\p{L})/ui', $promptText),
                    "Test #{$testId} reveals target word '{$word}' on screen"
                );
            }

            if (in_array($testId, [378, 380], true)) {
                $this->actingAs($user)->post(route('runExam', $exam->id), [
                    'question_id' => $test->id,
                    'exam_data_id' => $examData->id,
                    'answer' => $correctWords,
                ])->assertRedirect(route('testComplete', $exam->id));

                $examData->refresh();
                $this->assertSame('1.00', (string) $examData->points);
            }
        }
    }

    public function test_tts_text_backward_compatibility_and_admin_update(): void
    {
        $test320 = Test::findOrFail(320);
        $this->assertSame((string) $test320->data['question']['text'], $test320->getQuestionTtsText());

        $test375 = Test::findOrFail(375);
        $this->assertSame((string) ($test375->data['question']['text'] ?? ''), $test375->getQuestionTtsText());

        $admin = $this->createAdminUser();
        $doctor = $this->createDoctorUser();

        $this->actingAs($doctor)->get(route('doctor.preview-test', 375))
            ->assertStatus(200)
            ->assertSee('<audio', false);

        $test380 = Test::findOrFail(380);
        $this->actingAs($admin)->get(route('test.edit', 380))
            ->assertStatus(200)
            ->assertSee('name="data[question][tts_text]"', false)
            ->assertSee('КАТЕР', false);

        $data = $test380->data;
        $data['question']['text'] = 'Экранная инструкция';
        $data['question']['tts_text'] = 'Озвучка с секретным словом КИТ';

        $this->actingAs($admin)->patch(route('test.update', 380), [
            'name' => $test380->name,
            'data' => $data,
        ])->assertRedirect(route('test-group.show', $test380->group_id));

        $test380->refresh();
        $this->assertSame('Экранная инструкция', $test380->data['question']['text']);
        $this->assertSame('Озвучка с секретным словом КИТ', $test380->data['question']['tts_text']);
        $this->assertSame('Озвучка с секретным словом КИТ', $test380->getQuestionTtsText());

        $data['question']['tts_text'] = '';
        $this->actingAs($admin)->patch(route('test.update', 380), [
            'name' => $test380->name,
            'data' => $data,
        ])->assertRedirect(route('test-group.show', $test380->group_id));

        $test380->refresh();
        $this->assertSame('Экранная инструкция', $test380->getQuestionTtsText());
    }

    public function test_play_question_button_renders_with_speech_synthesis_fallback_when_ogg_is_missing(): void
    {
        config(['services.speechkit.api_key' => null]);

        $user = $this->createPatientUser();

        $fallbackTest = new Test([
            'name' => 'Тест fallback TTS без ogg',
            'group_id' => 29,
            'type' => Test::TYPE_CHOICE,
            'data' => [
                'question' => [
                    'type' => 'text',
                    'text' => 'Запомните слова.',
                    'tts_text' => "Запомните слова.\r\nКИТ\r\nМОСТ\r\nРЕКА",
                    'multiple' => '1',
                ],
                'answers' => [
                    ['mark' => '1', 'text' => 'КИТ'],
                    ['mark' => '1', 'text' => 'МОСТ'],
                    ['mark' => '1', 'text' => 'РЕКА'],
                    ['mark' => '0', 'text' => 'СТОЛ'],
                ],
            ],
        ]);
        $fallbackTest->created_by = $user->id;
        $fallbackTest->save();

        $this->assertNull($fallbackTest->getQuestionAudioUrl());

        [$exam] = $this->createExamWithTest($user, $fallbackTest->id);

        $response = $this->actingAs($user)->get(route('runExam', $exam->id));
        $response->assertStatus(200);

        $html = $response->getContent();
        $response->assertSee('id="playQuestion"', false);
        $response->assertSee('data-path=""', false);
        $response->assertSee('data-tts-source="speech-synthesis"', false);
        $response->assertSee('data-tts-lang="ru-RU"', false);
        $response->assertSee('data-tts-text="Запомните слова.', false);
        $response->assertSee('TestAudioSpeechFallback', false);

        $this->assertSame(1, preg_match('/<div class="test-question-prompt">\s*<p>(.*?)<\/p>\s*<\/div>/su', $html, $promptMatches));
        $promptText = trim(html_entity_decode(strip_tags($promptMatches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->assertSame('Запомните слова.', $promptText);
        $this->assertStringNotContainsString('КИТ', $promptText);
        $this->assertStringNotContainsString('МОСТ', $promptText);
        $this->assertStringNotContainsString('РЕКА', $promptText);
    }

    public function test_fix_broken_tests_command_is_idempotent(): void
    {
        $exitCode = Artisan::call('tests:fix-broken', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Все однозначно исправимые ошибки уже устранены', $output);
    }
}
