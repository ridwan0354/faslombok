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
        'code',
    ];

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

    public function getAreaNameAttribute(): ?string
    {
        $area = match ($this->code) {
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
