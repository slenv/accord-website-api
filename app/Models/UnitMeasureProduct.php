<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnitMeasureProduct extends Model
{
    protected $table = 'unidadmedida_producto';
    
    public function unit()
    {
        return $this->belongsTo(UnitMeasure::class, 'unidad_medida_id');
    }
}
