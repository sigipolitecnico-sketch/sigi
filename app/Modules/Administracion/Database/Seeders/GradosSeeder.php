<?php

namespace App\Modules\Administracion\Database\Seeders;

use App\Modules\Administracion\Models\Grado;
use Illuminate\Database\Seeder;

class GradosSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([1 => '1ro', 2 => '2do', 3 => '3ro', 4 => '4to', 5 => '5to'] as $numero => $nombre) {
            Grado::firstOrCreate(['numero' => $numero], ['nombre' => $nombre]);
        }
    }
}
