<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    protected $table = 'marca';
    protected $primaryKey = 'marca_id';
    
    protected $hidden = ['created_at', 'updated_at', 'estado'];

    public function products()
    {
        return $this->hasMany(Product::class, 'marca_id');
    }
}
