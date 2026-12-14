<?php

namespace Tests\Feature\Commands;

use Tests\TestCase;
use App\Models\CorsoDiStudi;
use App\Models\DocenteFoto;
use App\Models\Insegnamento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\DocenteController;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ImportDocentiFotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(DocenteController::CACHE_KEY);
        config([
            'docenti.foto.pausa_ms' => 0,
            'docenti.foto.siti'     => [
                ['base' => 'https://web.dmi.unict.it', 'elenchi' => ['/it/docenti']],
                ['base' => 'https://www.dieei.unict.it', 'elenchi' => ['/it/docenti']],
            ],
        ]);

        $this->seed(\DipartimentoTableSeeder::class);
        $this->seed(\CorsoDiStudiTableSeeder::class);

        foreach (['ALLEGRA DARIO', 'ZAPPALA\' GIUSEPPE', 'ROSSI MARIO', 'CAVALLARO ANDREA', 'GRECO ANTONIO LUCA', 'GRECO ANTONIO MARIA'] as $docente) {
            factory(Insegnamento::class)->create([
                'docente'   => $docente,
                'id_cds'    => CorsoDiStudi::first()->id,
            ]);
        }
    }

    private static function elenco(array $docenti): string
    {
        $righe = '';
        foreach ($docenti as $slug => $nome)
            $righe .= "<tr><td><a href=\"/docenti/$slug\">$nome</a></td><td>PA</td></tr>";

        return "<a href=\"/docenti/notizia\">Notizia</a><table id=\"persone\">$righe</table>";
    }

    private static function profilo(?string $foto): string
    {
        $avatar = $foto === null ? '' : "<div class=\"avatar size-xxl\"><img src=\"$foto\"></div>";
        return "<article>$avatar<h1>Nome COGNOME</h1></article>";
    }

    /** @test */
    public function stores_the_photo_of_each_teacher_found_in_the_opis_data(): void
    {
        Http::fake([
            'web.dmi.unict.it/it/docenti'                   => Http::response(self::elenco([
                'dario.allegra'     => 'ALLEGRA Dario',
                'giuseppe.zappala'  => 'ZAPPALÀ Giuseppe',
                'mario.rossi'       => 'ROSSI Mario',
                'anna.bianchi'      => 'BIANCHI Anna',
            ])),
            'web.dmi.unict.it/docenti/dario.allegra'        => Http::response(self::profilo('/foto_docenti/115.png?261214')),
            'web.dmi.unict.it/docenti/giuseppe.zappala'     => Http::response(self::profilo('https://www.dieei.unict.it/foto_docenti/9.jpg')),
            'web.dmi.unict.it/docenti/mario.rossi'          => Http::response(self::profilo('data:image/jpg;base64,/9j/4AAQ')),
            'www.dieei.unict.it/it/docenti'                 => Http::response(self::elenco([
                'giuseppe.zappala'  => 'Giuseppe Zappala\'',
            ])),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals(
            'https://web.dmi.unict.it/foto_docenti/115.png?261214',
            DocenteFoto::find('allegra-dario')->foto_url
        );
        $this->assertEquals('https://www.dieei.unict.it/foto_docenti/9.jpg', DocenteFoto::find('giuseppe-zappala')->foto_url);
        $this->assertNull(DocenteFoto::find('mario-rossi'));
        $this->assertEquals(2, DocenteFoto::count());

        // teachers missing from the OPIS data, and ones already seen on another site, cost no request
        Http::assertNotSent(function ($request) {
            return in_array($request->url(), [
                'https://web.dmi.unict.it/docenti/anna.bianchi',
                'https://web.dmi.unict.it/docenti/notizia',
                'https://www.dieei.unict.it/docenti/giuseppe.zappala',
            ]);
        });
        Http::assertSent(function ($request) {
            return $request->hasHeader('User-Agent', config('docenti.foto.user_agent'));
        });
    }

    /** @test */
    public function matches_a_name_with_extra_middle_names_only_when_unambiguous(): void
    {
        Http::fake([
            'web.dmi.unict.it/it/docenti'                       => Http::response(self::elenco([
                'andrea.cavallaro'  => 'Cavallaro Andrea Sebastiano Giovanni',
                'antonio.greco'     => 'Greco Antonio',
                'mario.bianchi'     => 'Bianchi Mario',
            ])),
            'web.dmi.unict.it/docenti/andrea.cavallaro'         => Http::response(self::profilo('/foto_docenti/1.jpg')),
            'www.dieei.unict.it/*'                              => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/1.jpg', DocenteFoto::find('andrea-cavallaro')->foto_url);
        $this->assertEquals(1, DocenteFoto::count());
        // two OPIS teachers fit "Greco Antonio", and "Bianchi Mario" shares one word only
        Http::assertNotSent(function ($request) {
            return in_array($request->url(), [
                'https://web.dmi.unict.it/docenti/antonio.greco',
                'https://web.dmi.unict.it/docenti/mario.bianchi',
            ]);
        });
    }

    /** @test */
    public function a_longer_name_never_takes_the_photo_of_a_teacher_listed_exactly(): void
    {
        Http::fake([
            'web.dmi.unict.it/it/docenti'                   => Http::response(self::elenco([
                'mario.luca.rossi'  => 'Rossi Mario Luca',
                'andrea.cavallaro'  => 'Cavallaro Andrea Sebastiano',
                'andrea.g.cavallaro' => 'Cavallaro Andrea Giovanni',
            ])),
            'web.dmi.unict.it/docenti/*'                    => Http::response(self::profilo('/foto_docenti/altro.jpg')),
            'www.dieei.unict.it/it/docenti'                 => Http::response(self::elenco(['mario.rossi' => 'Rossi Mario'])),
            'www.dieei.unict.it/docenti/mario.rossi'        => Http::response(self::profilo('/foto_docenti/7.jpg')),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://www.dieei.unict.it/foto_docenti/7.jpg', DocenteFoto::find('mario-rossi')->foto_url);
        // two listed people fold into CAVALLARO ANDREA: neither is taken
        $this->assertNull(DocenteFoto::find('andrea-cavallaro'));
    }

    /** @test */
    public function looks_on_the_next_site_when_the_first_has_no_photo(): void
    {
        Http::fake([
            'web.dmi.unict.it/it/docenti'                   => Http::response(self::elenco(['giuseppe.zappala' => 'ZAPPALÀ Giuseppe'])),
            'web.dmi.unict.it/docenti/giuseppe.zappala'     => Http::response(self::profilo(null)),
            'www.dieei.unict.it/it/docenti'                 => Http::response(self::elenco(['giuseppe.zappala' => 'ZAPPALA\' Giuseppe'])),
            'www.dieei.unict.it/docenti/giuseppe.zappala'   => Http::response(self::profilo('/foto_docenti/9.jpg')),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://www.dieei.unict.it/foto_docenti/9.jpg', DocenteFoto::find('giuseppe-zappala')->foto_url);
    }

    /** @test */
    public function keeps_the_stored_photo_when_the_profile_fails_to_load(): void
    {
        DocenteFoto::create([
            'docente'       => 'allegra-dario',
            'nome'          => 'ALLEGRA Dario',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/115.png',
            'profilo_url'   => 'https://web.dmi.unict.it/docenti/dario.allegra',
            'sito'          => 'web.dmi.unict.it',
        ]);
        Http::fake([
            'web.dmi.unict.it/it/docenti'               => Http::response(self::elenco(['dario.allegra' => 'ALLEGRA Dario'])),
            'web.dmi.unict.it/docenti/dario.allegra'    => Http::response('', 503),
            'www.dieei.unict.it/*'                      => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertNotNull(DocenteFoto::find('allegra-dario'));
    }

    /** @test */
    public function can_skip_teachers_that_already_have_a_photo(): void
    {
        DocenteFoto::create([
            'docente'       => 'allegra-dario',
            'nome'          => 'ALLEGRA Dario',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/115.png',
            'profilo_url'   => 'https://web.dmi.unict.it/docenti/dario.allegra',
            'sito'          => 'web.dmi.unict.it',
        ]);
        Http::fake([
            'web.dmi.unict.it/it/docenti'   => Http::response(self::elenco(['dario.allegra' => 'ALLEGRA Dario'])),
            'www.dieei.unict.it/*'          => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto', ['--solo-mancanti' => true])->assertExitCode(0);

        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://web.dmi.unict.it/docenti/dario.allegra';
        });
    }

    /** @test */
    public function drops_a_photo_removed_from_the_profile(): void
    {
        DocenteFoto::create([
            'docente'       => 'allegra-dario',
            'nome'          => 'ALLEGRA Dario',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/115.png',
            'profilo_url'   => 'https://web.dmi.unict.it/docenti/dario.allegra',
            'sito'          => 'web.dmi.unict.it',
        ]);
        Http::fake([
            'web.dmi.unict.it/it/docenti'               => Http::response(self::elenco(['dario.allegra' => 'ALLEGRA Dario'])),
            'web.dmi.unict.it/docenti/dario.allegra'    => Http::response(self::profilo(null)),
            'www.dieei.unict.it/*'                      => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertNull(DocenteFoto::find('allegra-dario'));
    }
}
