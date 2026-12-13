<?php

namespace App\Console\Commands;

use App\Models\Test;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateTestsTts extends Command
{
    private const AUDITORY_MEMORY_GROUP_IDS = [21, 29, 30];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tests:generate-tts
                            {--only-auditory : Генерировать только для тестов слуховой памяти (группы 21, 29, 30)}
                            {--id=* : Конкретные ID тестов для генерации}
                            {--force : Перегенерировать даже уже существующие .ogg-файлы}
                            {--dry-run : Показать список недостающих .ogg без запросов в SpeechKit}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Генерация недостающих .ogg-озвучек вопросов через Yandex SpeechKit в storage/app/public/tts/{id}/';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $onlyAuditory = (bool) $this->option('only-auditory');
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));

        if (!$dryRun && empty(config('services.speechkit.api_key'))) {
            $this->error('Не задан SPEECHKIT_API_KEY в .env / config(services.speechkit.api_key).');
            return self::FAILURE;
        }

        $query = Test::query()->orderBy('id');
        if ($onlyAuditory) {
            $query->whereIn('group_id', self::AUDITORY_MEMORY_GROUP_IDS);
        }
        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        }

        $tests = $query->get();
        $disk = Storage::disk('public');

        $alreadyExists = 0;
        $pending = [];

        foreach ($tests as $test) {
            $ttsText = trim(strip_tags($test->getQuestionTtsText()));
            if ($ttsText === '') {
                continue;
            }
            if ($onlyAuditory && empty($test->data['question']['tts_text']) && empty($ids)) {
                // В группе 29 тест #375 использует отдельный аудиофайл без списка слов, но если передан без --only-auditory — тоже покроется.
                continue;
            }

            $path = $test->questionAudioPath();
            if (!$force && $disk->exists($path)) {
                $alreadyExists++;
                continue;
            }

            $pending[] = [
                'test' => $test,
                'path' => $path,
                'action' => $disk->exists($path) ? 'перегенерация' : 'создание',
            ];
        }

        $this->info(sprintf(
            'Проверено тестов: %d | Уже с .ogg: %d | К генерации: %d',
            $tests->count(),
            $alreadyExists,
            count($pending)
        ));

        if (empty($pending)) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            foreach ($pending as $item) {
                $this->line(sprintf(
                    '  - Test #%d (%s) [%s]: %s',
                    $item['test']->id,
                    $item['test']->name,
                    $item['action'],
                    $item['path']
                ));
            }
            return self::SUCCESS;
        }

        $generated = 0;
        $failed = [];

        foreach ($pending as $index => $item) {
            /** @var Test $test */
            $test = $item['test'];
            $ok = $test->updateQuestionTts($force);

            if ($ok && $disk->exists($item['path'])) {
                $generated++;
                $size = $disk->size($item['path']);
                $this->line(sprintf(
                    '  [OK] Test #%d (%s) -> %s (%d B)',
                    $test->id,
                    $test->name,
                    $item['path'],
                    $size
                ));
            } else {
                $failed[] = $test->id;
                $this->error(sprintf('  [FAIL] Test #%d (%s) -> %s', $test->id, $test->name, $item['path']));
            }

            if ($index + 1 < count($pending)) {
                usleep(100000);
            }
        }

        $this->info(sprintf('Итог генерации: успешно %d, ошибок %d.', $generated, count($failed)));

        return empty($failed) ? self::SUCCESS : self::FAILURE;
    }
}
