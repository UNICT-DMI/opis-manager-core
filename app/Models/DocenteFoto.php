<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocenteFoto extends Model
{
    protected $table = 'docente_foto';

    protected $primaryKey = 'docente';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['docente', 'nome', 'foto_url', 'profilo_url', 'sito'];
}
