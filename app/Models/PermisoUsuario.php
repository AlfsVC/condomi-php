<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PermisoUsuario extends Model
{
    use HasFactory;

    protected $table = 'permiso_usuario';
    protected $primaryKey = 'id_permiso_usuario';
    protected $fillable = ['id_usuario', 'id_menu'];
}
