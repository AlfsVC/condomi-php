<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PermisoPerfil extends Model
{
    use HasFactory;

    protected $table = 'permiso_perfil';
    protected $primaryKey = 'id_permiso_perfil';
    protected $fillable = ['id_perfil', 'id_menu'];
}
