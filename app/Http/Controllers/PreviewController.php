<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamData;
use App\Models\Test;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Контроллер предпросмотра тестовых заданий для врача (строго без записи в БД).
 */
class PreviewController extends Controller
{
    private static int $writeGuardDepth = 0;
    private static bool $eloquentHooksRegistered = false;
    private static array $registeredConnectionIds = [];

    /**
     * Отобразить предпросмотр задания глазами пациента без создания Exam / ExamData.
     */
    public function show(Request $request, int $id): Response
    {
        $viewer = Auth::user();
        if (!$viewer || !$viewer->hasRole(User::ROLE_DOC, User::ROLE_ADMIN)) {
            abort(403);
        }

        // Режим предпросмотра задаётся принудительно на сервере независимо от query-параметров.
        $previewMode = true;

        self::activateWriteGuard();

        try {
            $model = Test::findOrFail($id);
            $answers = !empty($model->data['answers']) && is_iterable($model->data['answers'])
                ? collect($model->data['answers'])
                : collect();

            $html = view('test.view', [
                'model' => $model,
                'result' => null,
                'exam' => null,
                'examData' => null,
                'examTest' => null,
                'next' => null,
                'answers' => $answers,
                'points' => 0,
                'preview_mode' => $previewMode,
            ])->render();

            return response($html);
        } finally {
            self::deactivateWriteGuard();
        }
    }

    /**
     * Включить блокировку любых INSERT в таблицы exams и exam_data.
     */
    public static function activateWriteGuard(): void
    {
        self::registerWriteGuards();
        self::$writeGuardDepth++;
    }

    /**
     * Выключить текущий уровень блокировки INSERT в таблицы exams и exam_data.
     */
    public static function deactivateWriteGuard(): void
    {
        if (self::$writeGuardDepth > 0) {
            self::$writeGuardDepth--;
        }
    }

    /**
     * Проверить, активна ли программная блокировка предпросмотра.
     */
    public static function isWriteGuardActive(): bool
    {
        return self::$writeGuardDepth > 0;
    }

    /**
     * Зарегистрировать Eloquent- и DB-предохранители на время предпросмотра.
     */
    private static function registerWriteGuards(): void
    {
        if (!self::$eloquentHooksRegistered) {
            self::$eloquentHooksRegistered = true;

            Exam::creating(function () {
                if (self::$writeGuardDepth > 0) {
                    throw new \RuntimeException('INSERT into exams/exam_data is blocked in preview_mode');
                }
            });

            ExamData::creating(function () {
                if (self::$writeGuardDepth > 0) {
                    throw new \RuntimeException('INSERT into exams/exam_data is blocked in preview_mode');
                }
            });
        }

        $connection = DB::connection();
        $connectionId = spl_object_id($connection);

        if (!isset(self::$registeredConnectionIds[$connectionId])) {
            self::$registeredConnectionIds[$connectionId] = true;

            $connection->beforeExecuting(function (string $query) {
                if (self::$writeGuardDepth <= 0) {
                    return;
                }

                if (preg_match('/^\s*(?:insert|replace)\s+(?:ignore\s+)?(?:into\s+)?[`"\[]?(?:\w+\.)?(exams|exam_data)[`"\]]?(?:\s|\(|$)/i', $query, $matches)) {
                    throw new \RuntimeException(
                        sprintf('INSERT into %s is blocked in preview_mode', strtolower($matches[1]))
                    );
                }
            });
        }
    }
}
