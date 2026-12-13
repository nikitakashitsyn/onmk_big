<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class UsersExport extends Command
{
    protected $signature = 'users:export
                            {--path=storage/app/users_export.json : Путь к JSON-файлу экспорта}
                            {--id=* : Экспортировать только указанные ID пользователей}';

    protected $description = 'Безопасный экспорт пользователей (с оригинальными bcrypt-хэшами в файл, без вывода паролей в консоль)';

    public function handle(): int
    {
        $pathOpt = (string) $this->option('path');
        $fullPath = $this->resolvePath($pathOpt);
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));

        $query = DB::table('users')->orderBy('id');
        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        }

        $rows = $query->get();
        $exported = [];

        foreach ($rows as $row) {
            $roles = $this->decodeJsonField($row->roles);
            $jsonData = $this->decodeJsonField($row->jsonData);
            $password = (string) ($row->password ?? '');

            $exported[] = [
                'id' => (int) $row->id,
                'name' => $row->name,
                'login' => $row->login,
                'email' => $row->email,
                'email_verified_at' => $row->email_verified_at,
                'password' => $password,
                'password_sha256_8' => $password !== '' ? substr(hash('sha256', $password), 0, 8) : null,
                'roles' => $roles,
                'jsonData' => $jsonData,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        $dir = dirname($fullPath);
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'source_app_url' => config('app.url'),
            'count' => count($exported),
            'users' => $exported,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            $this->error('Не удалось сериализовать список пользователей в JSON.');
            return self::FAILURE;
        }

        File::put($fullPath, $json . PHP_EOL);
        @chmod($fullPath, 0600);

        $this->info(sprintf('Экспортировано пользователей: %d -> %s', count($exported), $fullPath));
        foreach ($exported as $item) {
            $rolesList = is_array($item['roles']) ? implode(',', $item['roles']) : '';
            if (str_contains($rolesList, 'ROLE_ADMIN') || !empty($ids) || (int) $item['id'] === 1) {
                $this->line(sprintf(
                    '  - id=%d | login=%s | email=%s | roles=%s | sha256_8=%s',
                    $item['id'],
                    json_encode($item['login'], JSON_UNESCAPED_UNICODE),
                    json_encode($item['email'], JSON_UNESCAPED_UNICODE),
                    $rolesList ?: 'none',
                    $item['password_sha256_8'] ?? 'EMPTY'
                ));
            }
        }

        return self::SUCCESS;
    }

    private function resolvePath(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }

    private function decodeJsonField($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string) $value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
