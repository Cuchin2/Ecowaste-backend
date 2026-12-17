<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'address',
        'reference',
        'is_default',
        'verified',
        // 👇 NUEVOS CAMPOS DE UBICACIÓN
        'country',
        'country_code',
        'state',
        'state_id',
        'city',
        'city_id',
        'district',
        'district_id',
        'zip_code', // 👈 AGREGADO: Para guardar el código postal
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'verified' => 'boolean',
        'state_id' => 'integer',
        'city_id' => 'integer',
        'district_id' => 'integer',

    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}