<?php

namespace Database\Factories;

use App\Models\CorsoDiStudi;
use App\Models\Dipartimento;
use Illuminate\Database\Eloquent\Factories\Factory;

class CorsoDiStudiFactory extends Factory
{
    /**
     * @var string
     */
    protected $model = CorsoDiStudi::class;

    public function definition(): array
    {
        $maxDipartimentoProgressive = Dipartimento::max('id');

        return [
            'unict_id'          => $this->faker->unique()->bothify('?##'),
            'nome'              => 'Corso di ' . $this->faker->word,
            'classe'            => $this->faker->bothify('?-##'),
            'anno_accademico'   => '2017/2018',
            'id_dipartimento'   => 1 + (rand() % $maxDipartimentoProgressive),
        ];
    }
}
