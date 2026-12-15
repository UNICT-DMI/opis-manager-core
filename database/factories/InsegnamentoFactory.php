<?php

namespace Database\Factories;

use App\Models\CorsoDiStudi;
use App\Models\Insegnamento;
use Illuminate\Database\Eloquent\Factories\Factory;

class InsegnamentoFactory extends Factory
{
    /**
     * @var string
     */
    protected $model = Insegnamento::class;

    public function definition(): array
    {
        $maxCorsoDiStudiProgressive = CorsoDiStudi::max('id');
        $idModulo = array($this->faker->numberBetween(2000, 10000), 0)[rand() % 2];
        $nomeModulo = $idModulo != null ? 'laboratorio' : null;

        return [
            'codice_gomp'       => 1 + Insegnamento::max('codice_gomp'),
            'nome'              => $this->faker->word,
            'anno_accademico'   => '2017/2018',
            'ssd'               => null,
            'anno'              => array(1, 2, 3)[rand() % 3],
            'semestre'          => array('I', 'II')[rand() % 2],
            'cfu'               => array(3, 6, 9, 12)[rand() % 4],
            'docente'           => $this->faker->lastName . ' ' . $this->faker->firstName,
            'canale'            => array('AL', 'MZ', 'no')[rand() % 3],
            'id_modulo'         => $idModulo,
            'nome_modulo'       => $nomeModulo,
            'tipo'              => null,
            'assegn'            => null,
            'id_cds'            => 1 + (rand() % $maxCorsoDiStudiProgressive),
        ];
    }
}
