<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'clase';
    protected $primaryKey = 'clase_id';
    
    protected $hidden = ['created_at', 'updated_at', 'estado'];

    public function products()
    {
        return $this->hasMany(Product::class, 'clase_id');
    }
}
