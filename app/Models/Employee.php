<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = ['name', 'position', 'base_salary', 'is_active', 'revision', 'last_reason'];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
