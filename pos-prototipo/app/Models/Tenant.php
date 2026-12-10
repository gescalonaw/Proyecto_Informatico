<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $fillable = ['nombre', 'slug', 'estado', 'max_sedes', 'max_usuarios', 'umbral_descuadre_clp',
        'terminos_aceptados_en', 'terminos_version'];

    protected $casts = ['terminos_aceptados_en' => 'datetime'];
}
