<?php

namespace Tests\Unit\Traits;

use Tests\TestCase;
use App\Models\CorsoDiStudi;
use App\Models\Dipartimento;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Foundation\Testing\RefreshDatabase;

class OpisModelFinderTest extends TestCase
{
    use RefreshDatabase; 

    #[Test]
    public function can_find_dipartimento_with_finder(): void
    {
        Dipartimento::factory()->create(); 
        $conventional = Dipartimento::first(); 
    
        $withFinder = Dipartimento::opisFindOrFail(
            $conventional->unict_id, 
            $conventional->anno_accademico
        ); 

        $this->assertEquals($conventional->id, $withFinder->id);
    }

    #[Test]
    public function can_find_corso_di_studi_with_finder(): void
    {
        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);
        $conventional = CorsoDiStudi::first(); 
    
        $withFinder = CorsoDiStudi::opisFindOrFail(
            $conventional->unict_id, 
            $conventional->anno_accademico
        ); 

        $this->assertEquals($conventional->id, $withFinder->id);
    }
}
