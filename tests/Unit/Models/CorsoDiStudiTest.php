<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\CorsoDiStudi;
use App\Models\Dipartimento;
use App\Models\Insegnamento;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorsoDiStudiTest extends TestCase
{
    use RefreshDatabase; 

    #[Test]
    public function can_get_dipartimento(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);

        $dipartimento = Dipartimento::first(); 
        $corsoDiStudi = CorsoDiStudi::first(); 

        $corsoDiStudi->id_dipartimento = $dipartimento->id; 
        $corsoDiStudi->save(); 

        $this->assertEquals($corsoDiStudi->id_dipartimento, $dipartimento->id); 
    }

    #[Test]
    public function dipartimento_attribute_is_instance_of_dipartimento(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        $this->assertTrue(CorsoDiStudi::first()->dipartimento instanceof Dipartimento); 
    }

    #[Test]
    public function dipartimento_function_is_instance_of_belongsTo(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        $this->assertTrue(CorsoDiStudi::first()->dipartimento() instanceof BelongsTo); 
    }

    #[Test]
    public function can_get_insegnamenti(): void 
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);

        $corsoDiStudi = CorsoDiStudi::first(); 
        $insegnamento = Insegnamento::factory()->create(); 

        $insegnamento->id_cds = $corsoDiStudi->id; 
        $insegnamento->save(); 

        $this->assertEquals($corsoDiStudi->insegnamenti[0]->id, $insegnamento->id); 
    }

    #[Test]
    public function insegnamenti_attribute_is_instance_of_collection(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        
        $this->assertTrue(CorsoDiStudi::first()->insegnamenti instanceof Collection); 
    }

    #[Test]
    public function insegnamenti_function_is_instance_of_has_many(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        $this->assertTrue(CorsoDiStudi::first()->insegnamenti() instanceof HasMany); 
    }

    #[Test]
    public function insegnamenti_elements_are_instance_of_insegnamento(): void 
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        $this->seed(\InsegnamentoTableSeeder::class);

        Insegnamento::first()->id_cds = CorsoDiStudi::first()->id; 
        $this->assertTrue(CorsoDiStudi::first()->insegnamenti[0] instanceof Insegnamento); 
    }

    #[Test]
    public function can_get_cds_updateable_fields(): void 
    {
        $updateable = ['scostamento_numerosita', 'scostamento_media', 'pesi_domande']; 

        $intersection = array_diff(CorsoDiStudi::getUpdateableFields(), $updateable); 

        $this->assertTrue(sizeof($intersection) == 0);
    }
}
