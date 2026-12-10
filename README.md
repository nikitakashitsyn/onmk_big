# ОНМК 2.0 — Тренажер когнитивной реабилитации

Веб-платформа для когнитивной реабилитации пациентов после острого нарушения мозгового кровообращения (ОНМК).

## Стек

- **Монолит (Backend + Frontend):** PHP 8.1, Laravel 8, Livewire 2, AdminLTE 3, Blade, предсобранные ассеты в `public/`
- **Веб-сервер в контейнере:** Apache 2.4 (`mod_rewrite`, `mod_headers`, поддержка HTTP Range для аудио/видео)
- **База данных:** MySQL 8.0

## Сетевая схема и отказоустойчивость

- Приложение доступно на хосте по порту `8200` (`${APP_PORT:-8200}:80`, диапазон `8200–8299`).
- База данных MySQL проброшена наружу на порт `5434` (`${DB_EXTERNAL_PORT:-5434}:3306`); внутри Docker-сети сервисы общаются через `db:3306`.
- Данные БД (`db_data`), загруженные медиафайлы/TTS (`app_storage`) и логи (`app_logs`) сохраняются в именованных Docker volumes.
- Для всех сервисов настроена политика `restart: unless-stopped` — контейнеры автоматически поднимаются после перезагрузки сервера.

---

## Быстрый запуск в Docker (локально)

1. Создайте `.env` из шаблона и задайте свои пароли БД (`DB_PASSWORD`, `DB_ROOT_PASSWORD`; `DB_USERNAME` не должен быть `root`):
   ```bash
   cp .env.example .env
   ```

2. Сгенерируйте `APP_KEY` и запишите его в `.env`:
   ```bash
   docker compose build app
   docker compose run --rm app php artisan key:generate --show
   ```
   Скопируйте полученную строку `base64:...` в переменную `APP_KEY=` в файле `.env`.

3. Соберите и запустите контейнеры (при первом старте с пустым volume MySQL автоматически распакует и загрузит дамп `database/dump/onmk_backup.zip` через `docker/mysql/init.sh`):
   ```bash
   docker compose up -d --build
   ```

4. *(Опционально)* Добавьте демо-пользователей (`TestDatasetSeeder`):
   ```bash
   docker compose exec app php artisan db:seed --force
   ```

5. Откройте в браузере: `http://localhost:8200`.

> Примечание: при первом развертывании импорт дампа объемом ~500 МБ занимает около 30–90 секунд; статус инициализации можно отслеживать командой `docker compose logs -f db`.

---

## Деплой на удаленный Linux-сервер

1. Клонируйте репозиторий или перенесите проект на сервер и перейдите в директорию проекта:
   ```bash
   cd /path/to/onmk
   cp .env.example .env
   ```

2. Отредактируйте `.env`:
   - Задайте `APP_URL=http://<IP_или_домен_сервера>:8200` (или `https://...` за reverse proxy).
   - Задайте надежные `DB_PASSWORD` и `DB_ROOT_PASSWORD`.
   - При наличии укажите `SPEECHKIT_API_KEY`.
   - Если перед контейнером стоит HTTPS reverse proxy (Nginx/Traefik/Caddy), установите `FORCE_HTTPS=true` и `TRUSTED_PROXIES=*`.

3. Сгенерируйте `APP_KEY` и вставьте его в `.env`:
   ```bash
   docker compose build app
   docker compose run --rm app php artisan key:generate --show
   ```

4. Запустите стек (база развернется автоматически из `database/dump/onmk_backup.zip`):
   ```bash
   docker compose up -d --build
   ```

5. Проверка состояния и логов:
   ```bash
   docker compose ps
   docker compose logs -f db app
   ```

### Обновление приложения на сервере

```bash
git pull
docker compose up -d --build
```

---

## Локальный запуск без Docker (для разработки)

Подробная инструкция для локальной разработки на Windows (PHP 8.1 + MySQL + Composer) находится в [docs/2_0.md](docs/2_0.md). Кратко:

```bash
cp .env.example .env
# В .env укажите DB_HOST=127.0.0.1 и локальные параметры БД
composer install
php artisan key:generate
php artisan storage:link
php artisan migrate
php artisan serve
```
