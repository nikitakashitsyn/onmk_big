<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Персональное назначение группы тестов пациенту от лечащего врача.
 */
class PatientAssignment extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'patient_assignments';

    protected $fillable = [
        'patient_id',
        'doctor_id',
        'test_group_id',
        'repetitions_total',
        'status',
        'doctor_comment',
    ];

    protected $casts = [
        'patient_id' => 'integer',
        'doctor_id' => 'integer',
        'test_group_id' => 'integer',
        'repetitions_total' => 'integer',
    ];

    protected $attributes = [
        'repetitions_total' => 1,
        'status' => self::STATUS_PENDING,
    ];

    /**
     * Список допустимых статусов назначения для валидации.
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_ACTIVE,
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
        ];
    }

    /**
     * Человекочитаемые подписи статусов назначения.
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Ожидает выполнения',
            self::STATUS_ACTIVE => 'Активно',
            self::STATUS_COMPLETED => 'Завершено',
            self::STATUS_CANCELLED => 'Отменено',
        ];
    }

    /**
     * Пациент, которому назначена группа тестов.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    /**
     * Лечащий врач, создавший назначение.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    /**
     * Назначенная группа тестов.
     */
    public function testGroup(): BelongsTo
    {
        return $this->belongsTo(TestGroup::class, 'test_group_id');
    }

    /**
     * Фильтр ожидающих выполнения назначений (в очереди).
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Детерминированная сортировка очереди назначений (FIFO).
     */
    public function scopeQueueOrder(Builder $query): Builder
    {
        return $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
    }

    /**
     * Фильтр только активных назначений.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Фильтр назначений для конкретного пациента.
     */
    public function scopeForPatient(Builder $query, int $patientId): Builder
    {
        return $query->where('patient_id', $patientId);
    }

    /**
     * Фильтр назначений, созданных конкретным врачом.
     */
    public function scopeForDoctor(Builder $query, int $doctorId): Builder
    {
        return $query->where('doctor_id', $doctorId);
    }
}
