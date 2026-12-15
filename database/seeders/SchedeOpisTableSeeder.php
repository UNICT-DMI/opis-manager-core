<?php

namespace Database\Seeders;

use App\Models\SchedeOpis;
use Illuminate\Database\Seeder;

class SchedeOpisTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        SchedeOpis::factory(200)->create(); 
    }
}
