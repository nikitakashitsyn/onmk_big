<?php

namespace App\Models;

use App\Notifications\userRegisteredNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Cmgmyr\Messenger\Traits\Messagable;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, Messagable;


    public $passw;
    public $mail;

    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_DOC = 'ROLE_DOCTOR';
    public const ROLE_USER = 'ROLE_USER';

    public const CAREGIVER_KEYS = ['name', 'relation', 'phone', 'email'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'login',
        'name',
        'email',
        'password',
        'roles',
        'jsonData',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'jsonData' => 'array',
        'roles' => 'array'
    ];

    public static function getAvailableLogin()
    {
        for ($i = 0; $i < 1000; $i++) {
            $rand = sprintf("%06d", mt_rand(100000, 999999));
            if (!User::whereLogin($rand)->exists()) {
                return $rand;
            }
        }
    }

    /**
     * @param mixed ...$roles
     * @return bool
     */
    public function hasRole(...$roles)
    {
        if (!is_array($this->roles)) {
            return false;
        }

        foreach ($roles as $role) {
            if (in_array($role, $this->roles)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Проверить, является ли пользователь пациентом (без ролей врача/администратора).
     */
    public function isPatient(): bool
    {
        return $this->hasRole(self::ROLE_USER)
            && !$this->hasRole(self::ROLE_ADMIN, self::ROLE_DOC);
    }

    /**
     * Проверить, завершил ли пользователь первичную анкету (с обратной совместимостью по legacy-данным).
     */
    public function hasCompletedQuestionnaire(): bool
    {
        $jsonData = is_array($this->jsonData) ? $this->jsonData : [];

        if (array_key_exists('questionnaire_completed', $jsonData)) {
            return (bool) $jsonData['questionnaire_completed'];
        }

        if (!empty($jsonData['questionnaire_completed_at'])) {
            return true;
        }

        // Совместимость с существующими пациентами, заполнившими анкету до введения явного флага.
        $results = $jsonData['results'] ?? null;

        return is_array($results) && count($results) > 0;
    }

    /**
     * Нужно ли перенаправлять пользователя на страницу «Анкета» при входе и открытии тренажёра.
     */
    public function needsQuestionnaireRedirect(): bool
    {
        return $this->isPatient() && !$this->hasCompletedQuestionnaire();
    }

    protected static function booted()
    {
        static::creating(function ($user) {
            if (empty($user->roles)) {
                $user->roles = [self::ROLE_USER];
            }
        });

//        static::created(function ($user) {
//            if (!empty($user->email)) {
//                $user->notify(new userRegisteredNotification($user));
//            }
//        });
    }

    public function routeNotificationForMail($notification)
    {
        return $this->mail;
    }

    public function scopeDoctors(Builder $query)
    {
        $query->whereJsonContains('roles', 'ROLE_DOCTOR');
    }

    public function patients()
    {
        return $this->hasMany(UserDoctor::class, 'doctor_id', 'id');
    }

    public function doctors()
    {
        return $this->hasManyThrough(User::class, UserDoctor::class, 'user_id', 'id', 'id', 'doctor_id');
    }

    public function exams()
    {
        return $this->hasMany(Exam::class, 'user_id', 'id');
    }

    public function patientAssignments()
    {
        return $this->hasMany(PatientAssignment::class, 'patient_id');
    }

    public function doctorAssignments()
    {
        return $this->hasMany(PatientAssignment::class, 'doctor_id');
    }

    public static function caregiverValidationRules(): array
    {
        return [
            'caregiver' => ['nullable', 'array'],
            'caregiver.name' => [
                'nullable',
                'required_with:caregiver.relation,caregiver.phone,caregiver.email',
                'string',
                'max:255',
            ],
            'caregiver.relation' => ['nullable', 'string', 'max:100'],
            'caregiver.phone' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, $value, \Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    $trimmed = trim((string) $value);
                    if ($trimmed === '') {
                        return;
                    }

                    if (!preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
                        $fail('Телефон ухаживающего лица может содержать только цифры, пробелы и символы +, -, (, ).');
                        return;
                    }

                    $digits = preg_replace('/\D/', '', $trimmed);
                    $digitCount = strlen($digits);
                    if ($digitCount < 7 || $digitCount > 15) {
                        $fail('Телефон ухаживающего лица должен содержать от 7 до 15 цифр.');
                    }
                },
            ],
            'caregiver.email' => ['nullable', 'email:rfc', 'max:255'],
        ];
    }

    public static function caregiverValidationMessages(): array
    {
        return [
            'caregiver.array' => 'Некорректный формат данных ухаживающего лица.',
            'caregiver.name.required_with' => 'Укажите ФИО ухаживающего лица, если заполнены его контакты или степень родства.',
            'caregiver.name.max' => 'ФИО ухаживающего лица не должно превышать :max символов.',
            'caregiver.relation.max' => 'Степень родства не должна превышать :max символов.',
            'caregiver.phone.max' => 'Телефон ухаживающего лица не должен превышать :max символов.',
            'caregiver.email.email' => 'Укажите корректный email ухаживающего лица.',
            'caregiver.email.max' => 'Email ухаживающего лица не должен превышать :max символов.',
        ];
    }

    public function getCaregiver(): array
    {
        $raw = is_array($this->jsonData['caregiver'] ?? null)
            ? $this->jsonData['caregiver']
            : [];

        $caregiver = [];
        foreach (self::CAREGIVER_KEYS as $key) {
            $caregiver[$key] = self::normalizeCaregiverValue($raw[$key] ?? null);
        }

        return $caregiver;
    }

    public function hasCaregiver(): bool
    {
        foreach ($this->getCaregiver() as $value) {
            if ($value !== null) {
                return true;
            }
        }

        return false;
    }

    public function setCaregiver(array $data): void
    {
        $jsonData = is_array($this->jsonData) ? $this->jsonData : [];

        $normalized = [];
        foreach (self::CAREGIVER_KEYS as $key) {
            $value = self::normalizeCaregiverValue($data[$key] ?? null);
            if ($key === 'email' && $value !== null) {
                $value = mb_strtolower($value);
            }
            $normalized[$key] = $value;
        }

        $jsonData['caregiver'] = $normalized;
        $this->jsonData = $jsonData;
    }

    private static function normalizeCaregiverValue($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }
}
