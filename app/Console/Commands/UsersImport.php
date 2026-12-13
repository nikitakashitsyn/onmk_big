<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UsersImport extends Command
{
    protected $signature = 'users:import
                            {--path=storage/app/users_export.json : Путь к JSON-файлу экспорта}
                            {--id=* : Импортировать только указанные ID из файла экспорта}
                            {--update-existing-passwords : Обновлять bcrypt-хэш у уже существующих пользователей при расхождении отпечатка}
                            {--force-id : Сохранять исходный ID из файла при вставке нового пользователя (если ID свободен)}
                            {--dry-run : Показать планируемые изменения без записи в БД}';

    protected $description = 'Идемпотентный импорт недостающих пользователей и/или обновление bcrypt-хэшей без сброса паролей и затирания результатов тестов';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updatePasswords = (bool) $this->option('update-existing-passwords');
        $forceId = (bool) $this->option('force-id');
        $filterIds = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $fullPath = $this->resolvePath((string) $this->option('path'));

        if (!is_file($fullPath)) {
            $this->error("Файл экспорта не найден: {$fullPath}");
            return self::FAILURE;
        }

        $raw = file_get_contents($fullPath);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $records = is_array($decoded['users'] ?? null)
            ? $decoded['users']
            : (is_array($decoded) && !empty($decoded) && array_values($decoded) === $decoded ? $decoded : null);

        if (!is_array($records)) {
            $this->error("Некорректный формат JSON в файле: {$fullPath}");
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('Режим предпросмотра (--dry-run): изменения в БД не записываются.');
        }

        $inserts = [];
        $updates = [];
        $skippedEmailConflicts = [];
        $passwordDiffNotices = [];
        $unchangedCount = 0;
        $checkedCount = 0;

        foreach ($records as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sourceId = (int) ($row['id'] ?? 0);
            if (!empty($filterIds) && !in_array($sourceId, $filterIds, true)) {
                continue;
            }

            $checkedCount++;
            $login = $this->normalizeNullableString($row['login'] ?? null);
            $email = $this->normalizeNullableString($row['email'] ?? null);
            $incomingPassword = (string) ($row['password'] ?? '');

            $existing = $this->findExistingUser($login, $email, $sourceId);

            if ($existing) {
                $existingUpdates = [];
                $existingHash = (string) ($existing->password ?? '');
                $existingSha8 = $this->shortSha256($existingHash);
                $incomingSha8 = $this->shortSha256($incomingPassword);

                if ($incomingPassword !== '' && $this->isValidBcryptHash($incomingPassword) && !hash_equals($existingHash, $incomingPassword)) {
                    if ($updatePasswords) {
                        $existingUpdates['password'] = $incomingPassword;
                        $existingUpdates['updated_at'] = now()->format('Y-m-d H:i:s');
                    } else {
                        $passwordDiffNotices[] = sprintf(
                            '  [!] id=%d (login=%s): пароль отличается (БД=%s, файл=%s) — добавьте --update-existing-passwords при необходимости обновить',
                            $existing->id,
                            json_encode($existing->login, JSON_UNESCAPED_UNICODE),
                            $existingSha8,
                            $incomingSha8
                        );
                    }
                }

                // Не перезаписываем существующие роли/ФИО/результаты тестов; заполняем только пустые поля
                if ($existing->roles === null && !empty($row['roles'])) {
                    $existingUpdates['roles'] = is_string($row['roles'])
                        ? $row['roles']
                        : json_encode($row['roles'], JSON_UNESCAPED_UNICODE);
                }

                if ($existing->email === null && $email !== null) {
                    $emailTaken = DB::table('users')
                        ->whereRaw('LOWER(email) = ?', [mb_strtolower($email, 'UTF-8')])
                        ->where('id', '!=', $existing->id)
                        ->exists();
                    if (!$emailTaken) {
                        $existingUpdates['email'] = $email;
                    }
                }

                if (!empty($existingUpdates)) {
                    $updates[] = [
                        'id' => (int) $existing->id,
                        'login' => $existing->login,
                        'old_sha8' => $existingSha8,
                        'new_sha8' => $incomingSha8,
                        'fields' => $existingUpdates,
                    ];
                } else {
                    $unchangedCount++;
                }

                continue;
            }

            if (!$this->isValidBcryptHash($incomingPassword)) {
                $skippedEmailConflicts[] = sprintf(
                    '  [SKIP] source_id=%d (login=%s): отсутствует валидный bcrypt-хэш',
                    $sourceId,
                    json_encode($login, JSON_UNESCAPED_UNICODE)
                );
                continue;
            }

            if ($email !== null) {
                $emailExists = DB::table('users')
                    ->whereRaw('LOWER(email) = ?', [mb_strtolower($email, 'UTF-8')])
                    ->exists();
                if ($emailExists) {
                    $skippedEmailConflicts[] = sprintf(
                        '  [SKIP] source_id=%d (login=%s, email=%s): email уже занят другой записью',
                        $sourceId,
                        json_encode($login, JSON_UNESCAPED_UNICODE),
                        json_encode($email, JSON_UNESCAPED_UNICODE)
                    );
                    continue;
                }
            }

            $rolesValue = $row['roles'] ?? ['ROLE_USER'];
            $jsonDataValue = $row['jsonData'] ?? null;

            $insertData = [
                'name' => $row['name'] ?? null,
                'login' => $login ?? '',
                'email' => $email,
                'email_verified_at' => $row['email_verified_at'] ?? null,
                'password' => $incomingPassword,
                'roles' => is_string($rolesValue) ? $rolesValue : json_encode($rolesValue, JSON_UNESCAPED_UNICODE),
                'jsonData' => $jsonDataValue === null ? null : (is_string($jsonDataValue) ? $jsonDataValue : json_encode($jsonDataValue, JSON_UNESCAPED_UNICODE)),
                'created_at' => $row['created_at'] ?? now()->format('Y-m-d H:i:s'),
                'updated_at' => $row['updated_at'] ?? now()->format('Y-m-d H:i:s'),
            ];

            if ($forceId && $sourceId > 0 && !DB::table('users')->where('id', $sourceId)->exists()) {
                $insertData['id'] = $sourceId;
            }

            $inserts[] = [
                'source_id' => $sourceId,
                'sha8' => $this->shortSha256($incomingPassword),
                'data' => $insertData,
            ];
        }

        $this->info(sprintf(
            'Проверено записей: %d | Новых к созданию: %d | Обновлений: %d | Без изменений: %d',
            $checkedCount,
            count($inserts),
            count($updates),
            $unchangedCount
        ));

        foreach ($updates as $item) {
            $changedKeys = implode(', ', array_keys($item['fields']));
            $pwdNote = isset($item['fields']['password'])
                ? sprintf(' (sha256_8: %s -> %s)', $item['old_sha8'], $item['new_sha8'])
                : '';
            $this->line(sprintf(
                '  [UPDATE] id=%d login=%s поля=[%s]%s',
                $item['id'],
                json_encode($item['login'], JSON_UNESCAPED_UNICODE),
                $changedKeys,
                $pwdNote
            ));
        }

        foreach ($inserts as $item) {
            $d = $item['data'];
            $idLabel = isset($d['id']) ? "id={$d['id']}" : 'auto_id';
            $this->line(sprintf(
                '  [CREATE] %s (source_id=%d) login=%s email=%s roles=%s sha256_8=%s',
                $idLabel,
                $item['source_id'],
                json_encode($d['login'], JSON_UNESCAPED_UNICODE),
                json_encode($d['email'], JSON_UNESCAPED_UNICODE),
                $d['roles'],
                $item['sha8']
            ));
        }

        foreach ($passwordDiffNotices as $notice) {
            $this->warn($notice);
        }
        foreach ($skippedEmailConflicts as $skipMsg) {
            $this->warn($skipMsg);
        }

        if (!$dryRun && (!empty($inserts) || !empty($updates))) {
            DB::transaction(function () use ($inserts, $updates) {
                foreach ($updates as $item) {
                    DB::table('users')
                        ->where('id', $item['id'])
                        ->update($item['fields']);
                }

                foreach ($inserts as $item) {
                    DB::table('users')->insert($item['data']);
                }
            });

            $this->info('Импорт успешно применён без изменения существующих результатов тестов.');
        }

        return self::SUCCESS;
    }

    private function findExistingUser(?string $login, ?string $email, int $sourceId): ?object
    {
        if ($login !== null) {
            $byExactLogin = DB::table('users')->where('login', $login)->first();
            if ($byExactLogin) {
                return $byExactLogin;
            }

            $byLowerLogin = DB::table('users')
                ->whereNotNull('login')
                ->where('login', '!=', '')
                ->whereRaw('LOWER(login) = ?', [mb_strtolower($login, 'UTF-8')])
                ->first();
            if ($byLowerLogin) {
                return $byLowerLogin;
            }
        }

        if ($email !== null) {
            $byEmail = DB::table('users')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email, 'UTF-8')])
                ->first();
            if ($byEmail) {
                // Если в файле и в БД совпадает email, но отличается login — убеждаемся, что это действительно тот же пользователь, а не коллизия id=1/id=40
                if ($login === null || (int) $byEmail->id === $sourceId || trim((string) $byEmail->login) === '') {
                    return $byEmail;
                }
            }
        }

        return null;
    }

    private function isValidBcryptHash(string $hash): bool
    {
        return preg_match('/^\$2[aby]\$\d{2}\$.{53}$/', $hash) === 1;
    }

    private function shortSha256(string $value): string
    {
        if ($value === '') {
            return 'EMPTY';
        }

        return substr(hash('sha256', $value), 0, 8);
    }

    private function normalizeNullableString($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function resolvePath(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }
}
