<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * App\Models\Test
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property int $group_id
 * @property array|null $data
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|Test newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Test newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Test query()
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereData($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereGroupId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Test whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Test extends Model
{
    use HasFactory;

    public $fillable = [
        'name',
        'type',
        'group_id',
        'data',
    ];

    protected $casts = [
        'data' => 'json',
    ];


    const TYPE_CHOICE = 'choice';
    const TYPE_INPUT = 'input';
    const TYPE_TABLES_SCHULTE = 'tables_schulte';

    const TYPES = [
        self::TYPE_CHOICE => 'Простой выбор',
        self::TYPE_INPUT => 'Ответ в виде текста',
        self::TYPE_TABLES_SCHULTE => 'Таблицы Шульте'
    ];


    public function type()
    {
        return self::TYPES[$this->type] ?? null;
    }

    public function getQuestionTtsText(): string
    {
        $ttsText = $this->data['question']['tts_text'] ?? null;
        if (is_string($ttsText) && trim($ttsText) !== '') {
            return $ttsText;
        }

        return (string) ($this->data['question']['text'] ?? '');
    }

    public function questionAudioPath()
    {
        $text = $this->getQuestionTtsText();

        return 'tts/' . $this->id . '/' . md5($text) . '.ogg';
    }

    public function getQuestionAudioUrl()
    {
        $text = trim($this->getQuestionTtsText());
        if ($text === '') {
            return null;
        }

        $path = $this->questionAudioPath();
        if (Storage::disk('public')->exists($path)) {
            return '/storage/' . ltrim($path, '/');
        }

        return null;
    }

    private function resolveCaBundlePath(): ?string
    {
        $configured = config('services.speechkit.ca_bundle');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $iniCa = trim((string) ini_get('curl.cainfo'));
        $iniOpenSsl = trim((string) ini_get('openssl.cafile'));
        if ($iniCa !== '' || $iniOpenSsl !== '') {
            return null;
        }

        $candidates = [
            getenv('SSL_CERT_FILE') ?: '',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public function updateQuestionTts(bool $force = false)
    {
        $rawText = trim(strip_tags($this->getQuestionTtsText()));
        if ($rawText === '') {
            return false;
        }

        $path = $this->questionAudioPath();

        if ($force || !Storage::disk('public')->exists($path)) {
            $apiKey = config('services.speechkit.api_key');
            if (empty($apiKey)) {
                return false;
            }

            $result = false;
            $url = "https://tts.api.cloud.yandex.net/speech/v1/tts:synthesize";

            $post = http_build_query([
                'text' => $rawText,
                'lang' => 'ru-RU',
            ]);
            $headers = ['Authorization: Api-Key ' . $apiKey];
            $ch = curl_init();

            curl_setopt($ch, CURLOPT_AUTOREFERER, TRUE);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, TRUE);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            if ($caBundle = $this->resolveCaBundlePath()) {
                curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
            }
            if ($post !== false) {
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

            $response = curl_exec($ch);
            if (!curl_errno($ch) && curl_getinfo($ch, CURLINFO_HTTP_CODE) == 200 && $response !== false && $response !== '') {
                Storage::disk('public')->put($path, $response);
                $result = true;
            }
            curl_close($ch);
            return $result;
        }

        return true;
    }

    /**
     * Вернуть непустые варианты ответа в виде коллекции.
     *
     * @return \Illuminate\Support\Collection
     */
    public function validAnswersCollection()
    {
        $answers = $this->data['answers'] ?? null;
        if (!is_iterable($answers)) {
            return collect();
        }

        return collect($answers)->filter(function ($answer) {
            if (!is_array($answer)) {
                return false;
            }
            $text = trim((string) ($answer['text'] ?? ''));
            $image = trim((string) ($answer['image'] ?? ''));

            return $text !== '' || $image !== '';
        })->values();
    }

    /**
     * Проверить, пригодно ли задание для показа пациенту.
     */
    public function isPlayable(): bool
    {
        $data = $this->data;
        if (!is_array($data)) {
            return false;
        }

        $question = $data['question'] ?? [];
        $qType = is_array($question) ? ($question['type'] ?? null) : null;
        if (in_array($qType, ['audio_with_text', 'video_with_text'], true)
            && trim((string) ($question['image'] ?? '')) === '') {
            return false;
        }

        if ($this->type === self::TYPE_TABLES_SCHULTE) {
            return !empty($data['schulte']) && is_array($data['schulte']);
        }

        return $this->validAnswersCollection()->isNotEmpty();
    }

    /**
     * Оценить ответ пользователя и вернуть баллы, ошибки и статус.
     *
     * @param  mixed  $submittedAnswer
     * @return array{points: float, errors: int, status: string}
     */
    public function evaluateAnswer($submittedAnswer): array
    {
        $points = 0.0;
        $errors = 0;
        $status = 'wrong';

        if ($this->type === self::TYPE_TABLES_SCHULTE) {
            if ($submittedAnswer === 'completed' || $submittedAnswer === 'Верно') {
                return ['points' => 1.0, 'errors' => 0, 'status' => 'success'];
            }

            return ['points' => 0.0, 'errors' => 0, 'status' => 'wrong'];
        }

        $answers = $this->data['answers'] ?? null;
        if (!is_iterable($answers)) {
            return ['points' => 0.0, 'errors' => 0, 'status' => 'wrong'];
        }

        $normalize = static function ($value): string {
            return mb_strtolower(trim((string) $value), 'UTF-8');
        };

        if (is_array($submittedAnswer)) {
            foreach ($submittedAnswer as $submittedItem) {
                $submittedStr = (string) $submittedItem;
                foreach ($answers as $answer) {
                    if (!is_array($answer)) {
                        continue;
                    }
                    $ansText = (string) ($answer['text'] ?? '');
                    $ansImage = trim((string) ($answer['image'] ?? ''));
                    $isTextMatch = trim($ansText) !== '' && $ansText === $submittedStr;
                    $isImageMatch = $ansImage !== '' && $ansImage === $submittedStr;

                    if ($isTextMatch || $isImageMatch) {
                        $mark = (float) str_replace(',', '.', (string) ($answer['mark'] ?? 0));
                        if ($mark > 0) {
                            $points += $mark;
                        } else {
                            $errors += 1;
                        }
                        break;
                    }
                }
            }

            if ($points > 0 && $errors === 0) {
                $status = 'success';
            }

            return ['points' => $points, 'errors' => $errors, 'status' => $status];
        }

        $submittedStr = (string) $submittedAnswer;

        foreach ($answers as $answer) {
            if (!is_array($answer)) {
                continue;
            }
            $mark = (float) str_replace(',', '.', (string) ($answer['mark'] ?? 0));
            $ansText = (string) ($answer['text'] ?? '');
            $ansImage = trim((string) ($answer['image'] ?? ''));

            if ($this->type === self::TYPE_INPUT) {
                $isTextMatch = trim($ansText) !== '' && $normalize($ansText) === $normalize($submittedStr);
                $isImageMatch = false;
            } else {
                $isTextMatch = trim($ansText) !== '' && $ansText === $submittedStr;
                $isImageMatch = $ansImage !== '' && $ansImage === $submittedStr;
            }

            if (($isTextMatch || $isImageMatch) && $mark > 0) {
                $status = 'success';
                $points += $mark;
                break;
            } elseif ($isTextMatch || $isImageMatch) {
                $errors += 1;
            }
        }

        return ['points' => $points, 'errors' => $errors, 'status' => $status];
    }

}
