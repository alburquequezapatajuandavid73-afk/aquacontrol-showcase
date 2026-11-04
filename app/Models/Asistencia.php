<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'asistencias';

    protected $fillable = [
        'user_id',
        'fecha',
        'hora_ingreso',
        'hora_salida',
        'estado',
        'registrado_por',
        'observacion',
    ];

    protected $casts = [
        'fecha' => 'date',
        'hora_ingreso' => 'datetime',
        'hora_salida' => 'datetime',
    ];

    // Relación con el trabajador
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Relación opcional para saber qué admin registró/modificó la asistencia
    public function registradoPorUser()
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}