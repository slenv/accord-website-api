<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    protected $table = 'producto';
    protected $primaryKey = 'producto_id';

    protected $hidden = [
        'created_at',
        'updated_at'
    ];

    public function category()
    {
        return $this->belongsTo(Category::class, 'clase_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'marca_id');
    }

    public function files()
    {
        return $this->hasOne(ProductFile::class, 'producto_id');
    }

    public function prices()
    {
        return $this->hasMany(UnitMeasureProduct::class, 'producto_id')
            ->join('unidad_medida as um', function ($join) {
                $join->on('um.unidad_medida_id', '=', 'unidadmedida_producto.unidad_medida_id')
                    ->where('um.sucursal_id', '=', 12);
            })
            ->join('unidad_medida as um', 'um.unidad_medida_id', '=', 'unidadmedida_producto.unidad_medida_id')
            ->select(
                'unidadmedida_producto.*',
                DB::raw("case when um.abreviatura = 'NIU' then 'UNIDAD' else um.unidad_medida end as unit_name"),
                DB::raw("case when um.abreviatura = 'NIU' then 'UND' else um.abreviatura end as abreviatura"),
            );
    }

    public function scopeWithImage($query)
    {
        return $query->addSelect([
            'image_url' => ProductFile::select('imagen1')
                ->whereColumn('producto_id', 'producto.producto_id')
                ->limit(1)
        ]);
    }

    public function scopeActive($query)
    {
        return $query->where('producto.estado', 1)
            ->where('producto.tipo_producto', 1); // Only items, no services
    }

    public function scopeWithStock($query)
    {
        return $query->addSelect([
            'existencias' => DB::table('almacen_producto')
                ->selectRaw('coalesce(sum(existencias), 0)')
                ->whereColumn('almacen_producto.producto_id', 'producto.producto_id')
                ->limit(1)
        ]);
    }
}
