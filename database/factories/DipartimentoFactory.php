<?php

namespace Database\Factories;

use App\Models\Dipartimento;
use Illuminate\Database\Eloquent\Factories\Factory;

class DipartimentoFactory extends Factory
{
    /**
     * @var string
     */
    protected $model = Dipartimento::class;

    public function definition(): array
    {
        return [
            'unict_id'          => Dipartimento::max('unict_id') + 1,
            'nome'              => 'Dipartimento ' . $this->faker->word,
            'anno_accademico'   => '2017/2018'
        ];
    }
}
