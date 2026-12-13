<?php

namespace App\Console\Commands;

use App\Models\Test;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FixBrokenTests extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tests:fix-broken
                            {--dry-run : Показать планируемые изменения без записи в БД и на диск}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Идемпотентное исправление повреждённых тестов, медиапутей и висячих связей в паках';

    /**
     * Тесты, где question.type ошибочно задан как text_with_image при отсутствии картинки задания.
     */
    private const QUESTION_TYPE_TEXT_FIX_IDS = [
        15,
        73, 74, 80, 81, 82, 83, 84, 85, 87, 88, 89,
        100, 101, 102,
        214, 215, 216, 220, 222, 223, 225, 226, 228, 229, 230, 231, 232,
        370,
    ];

    /**
     * Тесты запоминания 3 и 5 слов, где забыли включить множественный выбор (multiple = '1').
     */
    private const ENABLE_MULTIPLE_CHOICE_IDS = [
        297, 298, 299, 300, 301, 302, 303, 305, 306,
        377, 378, 379, 380, 381, 382, 383,
    ];

    /**
     * Группы тестов слуховой памяти, где диктуемые слова утекали в видимый question.text.
     */
    private const AUDITORY_MEMORY_GROUP_IDS = [21, 29, 30];

    /**
     * Разделитель между видимой инструкцией и диктуемыми словами для переноса в question.tts_text.
     */
    private const AUDITORY_INSTRUCTION_REGEX = '/^((?:Послушайте слова\. Запомните их и найдите затем в списке\.|Сейчас прозвучат 10 слов\. Послушайте внимательно\. После сигнала слова, которые запомнили, найдите в списке и отметьте в любом порядке\.))\s+(\S.*)$/su';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Режим предпросмотра (--dry-run): изменения в БД и на диск не записываются.');
        }

        $changes = [];
        $filesToCopy = [];

        $tests = Test::query()->orderBy('id')->get();

        foreach ($tests as $test) {
            $data = $test->data;
            if (!is_array($data)) {
                continue;
            }

            $originalData = $data;
            $reasons = [];

            $this->fixMisplacedQuestionImage($test, $data, $reasons);
            $this->fixQuestionType($test, $data, $reasons);
            $this->fixTest13AudioExtension($test, $data, $reasons, $filesToCopy);
            $this->fixTest84LabelLeak($test, $data, $reasons);
            $this->fixTest268StroopMarks($test, $data, $reasons);
            $this->fixTest95SingleChoice($test, $data, $reasons);
            $this->fixMemoryMultipleChoice($test, $data, $reasons);
            $this->fixAuditoryMemoryTextLeak($test, $data, $reasons);
            $this->fixTest384Typo($test, $data, $reasons);
            $this->fixTest79TomatoSynonyms($test, $data, $reasons);
            $this->fixTest401NullMark($test, $data, $reasons);
            $this->cleanupEmptyAndDuplicateAnswers($test, $data, $reasons);

            if ($data !== $originalData && !empty($reasons)) {
                $changes[] = [
                    'test' => $test,
                    'data' => $data,
                    'reasons' => $reasons,
                ];
            }
        }

        $orphanPackRefsCount = DB::table('test_packs_tests as tpt')
            ->leftJoin('tests as t', 't.id', '=', 'tpt.test_id')
            ->whereNull('t.id')
            ->count();

        if (empty($changes) && $orphanPackRefsCount === 0 && empty($filesToCopy)) {
            $this->info('Все однозначно исправимые ошибки уже устранены (изменений не требуется).');
        } else {
            if (!empty($changes)) {
                $this->info(sprintf('Найдено тестов для обновления: %d', count($changes)));
                foreach ($changes as $item) {
                    $this->line(sprintf(
                        '  - Test #%d (%s): %s',
                        $item['test']->id,
                        $item['test']->name,
                        implode('; ', $item['reasons'])
                    ));
                }
            }

            if (!empty($filesToCopy)) {
                foreach ($filesToCopy as $copy) {
                    $this->line(sprintf('  - Файл: %s -> %s', $copy['from'], $copy['to']));
                }
            }

            if ($orphanPackRefsCount > 0) {
                $this->line(sprintf('  - Висячих ссылок в test_packs_tests на удалённые тесты: %d', $orphanPackRefsCount));
            }

            if (!$dryRun) {
                foreach ($filesToCopy as $copy) {
                    $disk = Storage::disk('public');
                    if (!$disk->exists($copy['to']) && $disk->exists($copy['from'])) {
                        $disk->copy($copy['from'], $copy['to']);
                    }
                }

                DB::transaction(function () use ($changes, $orphanPackRefsCount) {
                    foreach ($changes as $item) {
                        /** @var Test $test */
                        $test = $item['test'];
                        $test->data = $item['data'];
                        $test->save();
                    }

                    if ($orphanPackRefsCount > 0) {
                        DB::table('test_packs_tests')
                            ->whereNotIn('test_id', DB::table('tests')->select('id'))
                            ->delete();
                    }
                });

                $this->info('Исправления успешно применены к БД и файлам.');
            }
        }

        $this->printManualReviewNotice();

        return self::SUCCESS;
    }

    private function fixMisplacedQuestionImage(Test $test, array &$data, array &$reasons): void
    {
        $question = $data['question'] ?? [];
        $answers = $data['answers'] ?? [];
        if (!is_array($question) || !is_array($answers) || count($answers) < 2) {
            return;
        }

        $qType = $question['type'] ?? null;
        $qImage = trim((string) ($question['image'] ?? ''));
        if (!in_array($qType, ['image', 'text_with_image'], true) || $qImage !== '') {
            return;
        }

        $imageIndices = [];
        $textOnlyIndices = [];
        foreach ($answers as $idx => $ans) {
            if (!is_array($ans)) {
                continue;
            }
            $img = trim((string) ($ans['image'] ?? ''));
            $txt = trim((string) ($ans['text'] ?? ''));
            if ($img !== '') {
                $imageIndices[] = $idx;
            } elseif ($txt !== '') {
                $textOnlyIndices[] = $idx;
            }
        }

        // Случай как в тесте #320: картинка задания попала ровно в один вариант, остальные варианты — текст.
        if (count($imageIndices) === 1 && count($textOnlyIndices) >= 1) {
            $idx = $imageIndices[0];
            $data['question']['image'] = $answers[$idx]['image'];
            unset($data['answers'][$idx]['image']);
            $reasons[] = sprintf('перенесено изображение задания из answers[%s] в question.image', (string) $idx);
        }
    }

    private function fixQuestionType(Test $test, array &$data, array &$reasons): void
    {
        if (!in_array((int) $test->id, self::QUESTION_TYPE_TEXT_FIX_IDS, true)) {
            return;
        }

        $qType = $data['question']['type'] ?? null;
        $qImage = trim((string) ($data['question']['image'] ?? ''));

        if ($qType === 'text_with_image' && $qImage === '') {
            $data['question']['type'] = 'text';
            $reasons[] = "question.type изменён с 'text_with_image' на 'text'";
        }
    }

    private function fixTest13AudioExtension(Test $test, array &$data, array &$reasons, array &$filesToCopy): void
    {
        if ((int) $test->id !== 13) {
            return;
        }

        $oldUrl = '/storage/questions/13/CPQtgCtVkjI9elOgSfUdQmb5cXX3MVtzjmJC5dnI.bin';
        $newUrl = '/storage/questions/13/CPQtgCtVkjI9elOgSfUdQmb5cXX3MVtzjmJC5dnI.mp3';
        $oldRel = 'questions/13/CPQtgCtVkjI9elOgSfUdQmb5cXX3MVtzjmJC5dnI.bin';
        $newRel = 'questions/13/CPQtgCtVkjI9elOgSfUdQmb5cXX3MVtzjmJC5dnI.mp3';

        if (($data['question']['image'] ?? null) !== $oldUrl) {
            return;
        }

        $disk = Storage::disk('public');
        if (!$disk->exists($oldRel)) {
            return;
        }

        $header = substr((string) $disk->get($oldRel), 0, 4);
        $isMp3 = substr($header, 0, 3) === 'ID3'
            || (strlen($header) >= 2 && ord($header[0]) === 0xFF && (ord($header[1]) & 0xE0) === 0xE0);

        if (!$isMp3) {
            return;
        }

        if (!$disk->exists($newRel)) {
            $filesToCopy[] = ['from' => $oldRel, 'to' => $newRel];
        }

        $data['question']['image'] = $newUrl;
        $reasons[] = 'аудио .bin преобразовано в .mp3 для корректного MIME-типа';
    }

    private function fixTest84LabelLeak(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 84 || empty($data['answers']) || !is_array($data['answers'])) {
            return;
        }

        $changed = false;
        foreach ($data['answers'] as $idx => $ans) {
            if (!is_array($ans)) {
                continue;
            }
            $hasImg = trim((string) ($ans['image'] ?? '')) !== '';
            $txt = $ans['text'] ?? null;
            $mark = isset($ans['mark']) ? (string) $ans['mark'] : null;

            if ($hasImg && ($txt === '0' || $txt === '1') && $txt === $mark) {
                $data['answers'][$idx]['text'] = null;
                $changed = true;
            }
        }

        if ($changed) {
            $reasons[] = 'очищены числовые подсказки 1/0 из текста картинок';
        }
    }

    private function fixTest268StroopMarks(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 268 || empty($data['answers']) || !is_array($data['answers'])) {
            return;
        }

        $changed = false;
        foreach ($data['answers'] as $idx => $ans) {
            if (!is_array($ans)) {
                continue;
            }
            $txt = trim((string) ($ans['text'] ?? ''));
            if (in_array($txt, ['Синий', 'Желтый'], true) && ($ans['mark'] ?? null) === '1') {
                $data['answers'][$idx]['mark'] = '0';
                $changed = true;
            }
        }

        if ($changed) {
            $reasons[] = 'исправлены баллы в Тесте Струпа 6 (верный только "Красный")';
        }
    }

    private function fixTest95SingleChoice(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 95) {
            return;
        }

        if (($data['question']['multiple'] ?? null) === '1') {
            $data['question']['multiple'] = '0';
            $reasons[] = 'отключён множественный выбор для одиночной оценочной шкалы';
        }
    }

    private function fixMemoryMultipleChoice(Test $test, array &$data, array &$reasons): void
    {
        if (!in_array((int) $test->id, self::ENABLE_MULTIPLE_CHOICE_IDS, true)) {
            return;
        }

        if (($data['question']['multiple'] ?? null) !== '1') {
            $data['question']['multiple'] = '1';
            $reasons[] = "включён множественный выбор (question.multiple = '1')";
        }
    }

    private function fixAuditoryMemoryTextLeak(Test $test, array &$data, array &$reasons): void
    {
        if (!in_array((int) $test->group_id, self::AUDITORY_MEMORY_GROUP_IDS, true)) {
            return;
        }

        $existingTts = $data['question']['tts_text'] ?? null;
        if (is_string($existingTts) && trim($existingTts) !== '') {
            return;
        }

        $rawText = (string) ($data['question']['text'] ?? '');
        if ($rawText === '' || !preg_match(self::AUDITORY_INSTRUCTION_REGEX, $rawText, $matches)) {
            return;
        }

        // Сохраняем исходную строку дословно (с пробелами и \r\n), чтобы md5()-хэш готовых .ogg не изменился.
        $data['question']['tts_text'] = $rawText;
        $data['question']['text'] = trim($matches[1]);
        $reasons[] = 'слова слухового стимула перенесены из question.text в question.tts_text (кэш TTS сохранён)';
    }

    private function fixTest384Typo(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 384) {
            return;
        }

        $changed = false;
        foreach (['tts_text', 'text'] as $field) {
            if (!isset($data['question'][$field]) || !is_string($data['question'][$field])) {
                continue;
            }
            $updated = preg_replace('/(?<!\p{L})грая(?!\p{L})/u', 'грач', $data['question'][$field]);
            if (is_string($updated) && $updated !== $data['question'][$field]) {
                $data['question'][$field] = $updated;
                $changed = true;
            }
        }

        if ($changed) {
            $reasons[] = 'исправлена опечатка "грая" -> "грач" в озвучке теста #384';
        }
    }

    private function fixTest79TomatoSynonyms(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 79 || empty($data['answers']) || !is_array($data['answers'])) {
            return;
        }

        $hasCombined = false;
        $hasTomato = false;
        $hasPomidor = false;

        foreach ($data['answers'] as $ans) {
            $txt = mb_strtolower(trim((string) ($ans['text'] ?? '')), 'UTF-8');
            if ($txt === 'томат, помидор') {
                $hasCombined = true;
            } elseif ($txt === 'томат') {
                $hasTomato = true;
            } elseif ($txt === 'помидор') {
                $hasPomidor = true;
            }
        }

        if ($hasCombined && (!$hasTomato || !$hasPomidor)) {
            $newAnswers = [];
            if (!$hasTomato) {
                $newAnswers[] = ['mark' => '1', 'text' => 'томат'];
            }
            if (!$hasPomidor) {
                $newAnswers[] = ['mark' => '1', 'text' => 'помидор'];
            }
            $data['answers'] = array_merge($newAnswers, $data['answers']);
            $reasons[] = 'разделены синонимы "томат" и "помидор" для TYPE_INPUT';
        }
    }

    private function fixTest401NullMark(Test $test, array &$data, array &$reasons): void
    {
        if ((int) $test->id !== 401 || empty($data['answers']) || !is_array($data['answers'])) {
            return;
        }

        $changed = false;
        foreach ($data['answers'] as $idx => $ans) {
            if (is_array($ans) && trim((string) ($ans['text'] ?? '')) !== '' && ($ans['mark'] ?? null) === null) {
                $data['answers'][$idx]['mark'] = '0';
                $changed = true;
            }
        }

        if ($changed) {
            $reasons[] = 'нормализован mark = null -> "0" у дистрактора';
        }
    }

    private function cleanupEmptyAndDuplicateAnswers(Test $test, array &$data, array &$reasons): void
    {
        if (!in_array($test->type, [Test::TYPE_CHOICE, Test::TYPE_INPUT], true)) {
            return;
        }
        if (empty($data['answers']) || !is_array($data['answers'])) {
            return;
        }

        $answers = $data['answers'];
        $nonEmpty = [];
        $emptyRemoved = 0;

        foreach ($answers as $ans) {
            if (!is_array($ans)) {
                $emptyRemoved++;
                continue;
            }
            $hasText = trim((string) ($ans['text'] ?? '')) !== '';
            $hasImage = trim((string) ($ans['image'] ?? '')) !== '';
            if (!$hasText && !$hasImage) {
                $emptyRemoved++;
                continue;
            }
            $nonEmpty[] = $ans;
        }

        // Не трогаем тест #372, у которого вообще нет заполненных ответов (выносится в ручной разбор).
        if (empty($nonEmpty)) {
            return;
        }

        if ($emptyRemoved > 0) {
            $answers = $nonEmpty;
            $reasons[] = sprintf('удалено пустых слотов ответов: %d', $emptyRemoved);
        }

        // Удаляем точные дубликаты вариантов в выборных и input-тестах (в т.ч. #167, #399).
        $deduped = [];
        $seen = [];
        $dupsRemoved = 0;
        foreach ($answers as $ans) {
            $key = mb_strtolower(trim((string) ($ans['text'] ?? '')), 'UTF-8') . '|' . trim((string) ($ans['image'] ?? ''));
            $mark = (float) str_replace(',', '.', (string) ($ans['mark'] ?? 0));
            if (isset($seen[$key]) && $mark <= 0) {
                $dupsRemoved++;
                continue;
            }
            $seen[$key] = true;
            $deduped[] = $ans;
        }

        if ($dupsRemoved > 0) {
            $answers = $deduped;
            $reasons[] = sprintf('удалено дублирующихся вариантов ответа: %d', $dupsRemoved);
        }

        $reindexed = array_values($answers);
        if ($reindexed !== $data['answers']) {
            if (array_keys($data['answers']) !== array_keys($reindexed) && $emptyRemoved === 0 && $dupsRemoved === 0) {
                $reasons[] = 'нормализованы индексы массива answers (0..N-1)';
            }
            $data['answers'] = $reindexed;
        }
    }

    private function printManualReviewNotice(): void
    {
        $this->newLine();
        $this->warn('Спорные тесты, требующие решения методиста/контент-редактора (НЕ изменены автоматически):');
        $manualItems = [
            '#163 (внимание_8_Фрукты)' => 'Не задан правильный ответ (варианты: 10, 11, 14 — зависит от подсчёта двух вишен на стеблях).',
            '#166 (внимание_9_Предметы 2)' => 'Не задан правильный ответ (варианты: 10, 11, 16 — 9 предметов внутри + ведро = 10 или 11).',
            '#236 (Гнозис слуховой_Кастаньеты)' => 'Изображение кастаньет прикреплено к 1 из 3 вариантов (сетка в шаблоне починена, но картинка подсказывает ответ).',
            '#371 (Память на образы_зрительные_5)' => 'Отсутствует сводная картинка стимула для 20-сек показа (5 картинок лежат в скрытых на это время ответах).',
            '#372 (Память на образы_зрительные_6)' => 'Пустые варианты ответа для типа choice; несовпадение таймера (5 сек при тексте "20 секунд").',
            '#385 (Гнозис слуховой_Волк)' => 'Тип audio_with_text, но аудиофайл отсутствует на диске.',
            '#394, #395 (Вставить слово_9, _10)' => 'В тексте вопроса 2 пропуска ("…"), а интерфейс TYPE_INPUT даёт 1 поле (максимум 0,5 балла).',
            '#416, #423, #424, #426, #427 (Эмоции)' => 'Балл правильного ответа указан как "0,1" вместо "1" (уточнить весовую шкалу).',
            '#421, #429' => 'Пустые заготовки (data = NULL). Исключены из случайной выдачи getRandomTest().',
        ];
        foreach ($manualItems as $id => $desc) {
            $this->line("  * $id: $desc");
        }
    }
}
