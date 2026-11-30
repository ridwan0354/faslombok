<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'name',
        'area_name',
        'code',
        'teacher_access_token',
        'teacher_can_edit',
    ];

    protected function casts(): array
    {
        return [
            'teacher_can_edit' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Group $group) {
            if (empty($group->teacher_access_token)) {
                $group->teacher_access_token = bin2hex(random_bytes(16));
            }
            if ($group->teacher_can_edit === null) {
                $group->teacher_can_edit = true;
            }
        });
    }

    public function ensureTeacherAccessToken(): string
    {
        if (empty($this->teacher_access_token)) {
            $this->teacher_access_token = bin2hex(random_bytes(16));
            $this->save();
        }

        return $this->teacher_access_token;
    }

    public function teacherPortalUrl(): string
    {
        return route('teacher.portal', $this->ensureTeacherAccessToken());
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function participants()
    {
        return $this->hasMany(Participant::class);
    }

    public function teams()
    {
        return $this->hasMany(Team::class);
    }

    public function getAreaNameAttribute(?string $value = null): ?string
    {
        $area = !empty(trim((string) $value))
            ? trim((string) $value)
            : match ($this->code) {
                'AMP' => 'Ampenan',
                'MTR' => 'Mataram',
                'CKR' => 'Cakranegara',
                'SDK' => 'Sandik',
                'PRY' => 'Praya',
                'PGT' => 'Pagutan',
                'PRM' => 'Perumnas',
                'NRM' => 'Narmada',
                'SLG' => 'Selong',
                default => null,
            };

        if ($area && strcasecmp($area, (string) $this->name) !== 0) {
            return $area;
        }

        return null;
    }
}
