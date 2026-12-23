<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeProjectTask extends Model
{
    protected $fillable = ['name', 'done', 'sort'];

    protected $casts = ['home_project_id' => 'integer', 'done' => 'boolean', 'sort' => 'integer'];

    public function project() { return $this->belongsTo(HomeProject::class, 'home_project_id'); }
}
