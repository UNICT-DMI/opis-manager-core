<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\CorsoDiStudi;
use App\Models\Dipartimento;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DipartimentoTest extends TestCase
{
    use RefreshDatabase; 

    #[Test]
    public function can_get_corsi_di_studi(): void 
    {
        $dipartimento = Dipartimento::factory()->create(); 
        $corsoDiStudi = CorsoDiStudi::factory()->create(); 
        $corsoDiStudi->id_dipartimento = $dipartimento->id; 
        $corsoDiStudi->save(); 

        $this->assertEquals($dipartimento->corsiDiStudi[0]->id, $corsoDiStudi->id); 
    }

    #[Test]
    public function corsi_di_studi_attribute_is_istance_of_collection(): void 
    {
        $dipartimento = Dipartimento::factory()->create(); 

        $this->assertTrue($dipartimento->corsiDiStudi instanceof Collection); 
    }

    #[Test]
    public function corsi_di_studi_elements_are_instance_of_corso_di_studi(): void 
    {
        $dipartimento = Dipartimento::factory()->create(); 
        $corsoDiStudi = CorsoDiStudi::factory()->create(); 
        $corsoDiStudi->id_dipartimento = $dipartimento->id; 
        $corsoDiStudi->save(); 

        $this->assertTrue($dipartimento->corsiDiStudi[0] instanceof CorsoDiStudi); 
    }

    #[Test]
    public function corsi_di_studi_function_is_istance_of_relation(): void 
    {
        $dipartimento = Dipartimento::factory()->create(); 

        $this->assertTrue($dipartimento->corsiDiStudi() instanceof HasMany); 
    }
}
