<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $fillable = ['organization_id', 'type', 'prefix', 'year', 'next_number'];
}
