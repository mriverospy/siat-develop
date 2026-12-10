<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

class PermisoMicrodatosSeeder extends Seeder
{
    public function run(): void
    {
        $permiso = Permiso::firstOrCreate(['name' => 'microdatos-export'], ['display_name' => 'Descargar Microdatos']);
        $rol = Rol::where('name', 'administrador')->first();
        if ($rol && !$rol->permisos()->where('permiso_id', $permiso->id)->exists()) $rol->attachPermission($permiso);
    }
}
