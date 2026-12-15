<?php

namespace Tests\Feature\Controllers;

use Tests\TestCase;
use App\Models\CorsoDiStudi;
use App\Models\Insegnamento;
use App\Models\SchedeOpis;
use App\Models\DocenteFoto;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use App\Http\Controllers\DocenteController;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DocenteControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(DocenteController::CACHE_KEY);

        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);

        $cds = CorsoDiStudi::first();
        $insegnamenti = [
            ['MULTIMEDIA',          '2018/2019', 'ALLEGRA DARIO'],
            ['MULTIMEDIA',          '2019/2020', 'DARIO ALLEGRA'],
            ['AUDIO PROCESSING',    '2024/2025', 'ALLEGRA Dario'],
            ['GENETICA',            '2024/2025', 'ALLEGRA STEFANIA'],
            ['FISICA',              '2017/2018', '-- manca ! --'],
            ['CHIMICA',             '2017/2018', null],
        ];

        foreach ($insegnamenti as [$nome, $anno, $docente]) {
            Insegnamento::factory()->create([
                'nome'              => $nome,
                'anno_accademico'   => $anno,
                'docente'           => $docente,
                'id_cds'            => $cds->id,
            ]);
        }
    }

    #[Test]
    public function groups_name_variants_into_one_docente(): void
    {
        $response = $this->json('GET', 'api/v2/docenti');

        $response->assertStatus(200);
        $response->assertJsonCount(2);
        $response->assertJson([
            [
                'id'                => 'allegra-dario',
                'nome'              => 'Allegra Dario',
                'anni'              => ['2018/2019', '2019/2020', '2024/2025'],
                'n_insegnamenti'    => 3,
            ],
            [
                'id'                => 'allegra-stefania',
                'nome'              => 'Allegra Stefania',
                'varianti'          => ['ALLEGRA STEFANIA'],
                'anni'              => ['2024/2025'],
                'n_insegnamenti'    => 1,
            ],
        ]);

        $varianti = $response->json('0.varianti');
        sort($varianti);
        $this->assertEquals(['ALLEGRA DARIO', 'ALLEGRA Dario', 'DARIO ALLEGRA'], $varianti);
    }

    #[Test]
    public function returns_insegnamenti_of_a_docente_with_cds_and_dipartimento(): void
    {
        $cds = CorsoDiStudi::first();

        $response = $this->json('GET', 'api/v2/docenti/allegra-dario/insegnamenti');

        $response->assertStatus(200);
        $response->assertJson([
            'id'    => 'allegra-dario',
            'nome'  => 'Allegra Dario',
        ]);
        $response->assertJsonCount(3, 'insegnamenti');
        $response->assertJsonPath('insegnamenti.0.anno_accademico', '2024/2025');
        $response->assertJsonPath('insegnamenti.0.nome', 'AUDIO PROCESSING');
        $response->assertJsonPath('insegnamenti.0.cds.id', $cds->id);
        $response->assertJsonPath('insegnamenti.0.cds.classe', $cds->classe);
        $response->assertJsonPath('insegnamenti.0.dipartimento.id', $cds->dipartimento->id);
        $response->assertJsonPath('insegnamenti.0.dipartimento.nome', $cds->dipartimento->nome);
    }

    #[Test]
    public function returns_the_schede_opis_of_each_insegnamento(): void
    {
        $audio = Insegnamento::where('nome', 'AUDIO PROCESSING')->first();
        SchedeOpis::factory()->create([
            'anno_accademico'   => '2024/2025',
            'id_insegnamento'   => $audio->id,
        ]);

        $response = $this->json('GET', 'api/v2/docenti/allegra-dario/insegnamenti');

        $response->assertJsonPath('insegnamenti.0.schedeopis.id_insegnamento', $audio->id);
        $this->assertCount(5, $response->json('insegnamenti.0.schedeopis.domande.0'));
        $response->assertJsonPath('insegnamenti.1.schedeopis', null);
    }

    #[Test]
    public function returns_the_photo_of_each_docente_when_known(): void
    {
        DocenteFoto::create([
            'docente'       => 'allegra-dario',
            'nome'          => 'ALLEGRA Dario',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/115.png',
            'profilo_url'   => 'https://web.dmi.unict.it/docenti/dario.allegra',
            'sito'          => 'web.dmi.unict.it',
        ]);

        $this->json('GET', 'api/v2/docenti')
            ->assertJsonPath('0.foto', 'https://web.dmi.unict.it/foto_docenti/115.png')
            ->assertJsonPath('1.foto', null);
        $this->json('GET', 'api/v2/docenti/allegra-dario/insegnamenti')
            ->assertJsonPath('foto', 'https://web.dmi.unict.it/foto_docenti/115.png');
        $this->json('GET', 'api/v2/docenti/allegra-stefania/insegnamenti')
            ->assertJsonPath('foto', null);
    }

    #[Test]
    public function unknown_docente_returns_not_found(): void
    {
        $this->json('GET', 'api/v2/docenti/nessuno-sconosciuto/insegnamenti')
            ->assertStatus(404);
    }
}
