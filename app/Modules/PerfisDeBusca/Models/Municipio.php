<?php

namespace App\Modules\PerfisDeBusca\Models;

use Illuminate\Database\Eloquent\Model;

class Municipio extends Model
{
    protected $primaryKey = 'codigo_ibge';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    public function distanciaKm(self $outro): ?float
    {
        if ($this->latitude === null || $outro->latitude === null) {
            return null;
        }
        [$a, $b] = [deg2rad($this->latitude), deg2rad($outro->latitude)];
        $h = sin(($b - $a) / 2) ** 2 + cos($a) * cos($b) * sin(deg2rad($outro->longitude - $this->longitude) / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($h)));
    }
}
