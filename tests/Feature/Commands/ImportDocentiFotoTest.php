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

    private static function profilo(?string $foto, ?string $persona = null): string
    {
        $avatar = $foto === null ? '' : "<div class=\"avatar size-xxl\"><img src=\"$foto\"></div>";
        $script = $persona === null ? '' : "<script>$('#from_iris').load('/get_pubblicazioni.php?cf=$persona',function(){});</script>";
        return "<article>$avatar<h1>Nome COGNOME</h1></article>$script";
    }

    /**
     * @param  array $docenti  uid => [nome, codici degli insegnamenti]
     */
    private static function elencoCorso(array $docenti): string
    {
        $righe = '';
        foreach ($docenti as $uid => [$nome, $codici]) {
            $insegnamenti = implode('', array_map(function ($codice) {
                return "<li>$codice - INSEGNAMENTO 1</li>";
            }, $codici));
            $righe .= "<tr><td><a href=\"/corsi/l-31/docenti/$uid\">$nome</a></td><td><ul>$insegnamenti</ul></td></tr>";
        }

        return "<table>$righe</table>";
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
            '*'                                             => Http::response('', 404),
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
            '*'                                                 => Http::response('', 404),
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
            '*'                                             => Http::response('', 404),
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
            '*'                                             => Http::response('', 404),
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
            '*'                                         => Http::response('', 404),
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
            '*'                             => Http::response('', 404),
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
            '*'                                         => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertNull(DocenteFoto::find('allegra-dario'));
    }

    /** @test */
    public function finds_teachers_listed_only_by_a_course(): void
    {
        $codice = Insegnamento::where('docente', 'ROSSI MARIO')->value('codice_gomp');
        Http::fake([
            'web.dmi.unict.it/'                         => Http::response('<a href="corsi/l-31">L-31</a><a href="corsi/lm-18">LM-18</a><a href="/it/corsi/L-31/presentazione">Corso</a><a href="https://www.unict.it/corsi/l-1">Altro</a>'),
            'web.dmi.unict.it/it/docenti'               => Http::response(self::elenco(['dario.allegra' => 'ALLEGRA Dario'])),
            'web.dmi.unict.it/docenti/dario.allegra'    => Http::response(self::profilo(null, 'YQ==')),
            'web.dmi.unict.it/corsi/l-31/docenti'       => Http::response(self::elencoCorso([
                'uid.YQ=='  => ['Allegra Dario', [Insegnamento::where('docente', 'ALLEGRA DARIO')->value('codice_gomp')]],
                'uid.Yg=='  => ['Rossi Mario', [$codice + 1000, $codice]],
            ])),
            // the courses in English link the same profile with a query string
            'web.dmi.unict.it/corsi/lm-18/docenti'      => Http::response(self::elencoCorso([
                'uid.Yg==?eng'  => ['Rossi Mario', [$codice]],
            ])),
            'web.dmi.unict.it/docenti/uid.Yg=='         => Http::response(self::profilo('/foto_docenti/5.jpg')),
            '*'                                         => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $foto = DocenteFoto::find('mario-rossi');
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/5.jpg', $foto->foto_url);
        $this->assertEquals('https://web.dmi.unict.it/docenti/uid.Yg==', $foto->profilo_url);
        // the staff page of the same site already said there is no photo
        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://web.dmi.unict.it/docenti/uid.YQ==';
        });
    }

    /** @test */
    public function a_teacher_verified_on_one_site_is_followed_to_the_others(): void
    {
        $codice = Insegnamento::where('docente', 'ROSSI MARIO')->value('codice_gomp');
        Http::fake([
            'web.dmi.unict.it/'                         => Http::response('<a href="/corsi/l-31">L-31</a>'),
            'web.dmi.unict.it/corsi/l-31/docenti'       => Http::response(self::elencoCorso(['uid.Yg==' => ['Rossi Mario', [$codice + 1000]]])),
            'web.dmi.unict.it/docenti/uid.Yg=='         => Http::response(self::profilo('/foto_docenti/5.jpg', 'Yg==')),
            'www.dieei.unict.it/'                       => Http::response('<a href="/corsi/l-8">L-8</a>'),
            'www.dieei.unict.it/corsi/l-8/docenti'      => Http::response(self::elencoCorso(['uid.Yg==' => ['Rossi Mario', [$codice]]])),
            'www.dieei.unict.it/docenti/uid.Yg=='       => Http::response(self::profilo(null)),
            '*'                                         => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/5.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_course_listing_needs_a_shared_course_and_a_single_person(): void
    {
        $this->fotoSalvata('andrea-cavallaro', 'https://web.dmi.unict.it/docenti/andrea.cavallaro');
        $rossi = Insegnamento::where('docente', 'ROSSI MARIO')->value('codice_gomp');
        $cavallaro = Insegnamento::where('docente', 'CAVALLARO ANDREA')->value('codice_gomp');
        Http::fake([
            'web.dmi.unict.it/'                     => Http::response('<a href="/corsi/l-31">L-31</a>'),
            'web.dmi.unict.it/corsi/l-31/docenti'   => Http::response(self::elencoCorso([
                'uid.YQ=='  => ['Rossi Mario', [$rossi + 1]],
                'uid.Yg=='  => ['Cavallaro Andrea', [$cavallaro]],
            ])),
            'www.dieei.unict.it/'                   => Http::response('<a href="/corsi/l-8">L-8</a>'),
            'www.dieei.unict.it/corsi/l-8/docenti'  => Http::response(self::elencoCorso([
                'uid.Yw=='  => ['Cavallaro Andrea', [$cavallaro]],
            ])),
            'web.dmi.unict.it/it/docenti'           => Http::response(self::elenco(['andrea.cavallaro' => 'Cavallaro Andrea'])),
            'web.dmi.unict.it/docenti/*'            => Http::response(self::profilo('/foto_docenti/altro.jpg')),
            '*'                                     => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals(0, DocenteFoto::count());
    }

    /** @test */
    public function a_staff_profile_of_a_namesake_gives_way_to_the_one_found_by_course(): void
    {
        DocenteFoto::create([
            'docente'       => 'mario-rossi',
            'nome'          => 'Rossi Mario Luigi',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/altro.jpg',
            'profilo_url'   => 'https://web.dmi.unict.it/docenti/mario.luigi.rossi',
            'sito'          => 'web.dmi.unict.it',
        ]);
        Http::fake([
            'web.dmi.unict.it/'                             => Http::response('<a href="/corsi/l-31">L-31</a>'),
            'web.dmi.unict.it/it/docenti'                   => Http::response(self::elenco([
                'mario.luigi.rossi' => 'Rossi Mario Luigi',
                'dario.allegra'     => 'ALLEGRA Dario',
            ])),
            'web.dmi.unict.it/docenti/mario.luigi.rossi'    => Http::response(self::profilo('/foto_docenti/altro.jpg', 'YQ==')),
            'web.dmi.unict.it/docenti/dario.allegra'        => Http::response(self::profilo('/foto_docenti/115.png', 'Yw==')),
            'web.dmi.unict.it/corsi/l-31/docenti'           => Http::response(self::elencoCorso([
                'uid.Yg=='  => ['Rossi Mario', [Insegnamento::where('docente', 'ROSSI MARIO')->value('codice_gomp')]],
                'uid.Yw=='  => ['Allegra Dario', [Insegnamento::where('docente', 'ALLEGRA DARIO')->value('codice_gomp')]],
            ])),
            'web.dmi.unict.it/docenti/uid.Yg=='             => Http::response(self::profilo(null, 'Yg==')),
            '*'                                             => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertNull(DocenteFoto::find('mario-rossi'));
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/115.png', DocenteFoto::find('allegra-dario')->foto_url);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://web.dmi.unict.it/docenti/uid.Yg==';
        });
    }

    /**
     * Siti in cui "Rossi Mario" ha il profilo uid.Yg== nei corsi e mario.rossi nell'elenco del personale.
     */
    private function fakeRossi(string $personale, string $corso, int $statoCorsi = 200): void
    {
        Http::fake([
            'web.dmi.unict.it/'                     => Http::response('<a href="/corsi/l-31">L-31</a>'),
            'web.dmi.unict.it/it/docenti'           => Http::response(self::elenco(['mario.rossi' => 'Rossi Mario'])),
            'web.dmi.unict.it/docenti/mario.rossi'  => Http::response($personale),
            'web.dmi.unict.it/corsi/l-31/docenti'   => Http::response(self::elencoCorso([
                'uid.Yg=='  => ['Rossi Mario', [Insegnamento::where('docente', 'ROSSI MARIO')->value('codice_gomp')]],
            ]), $statoCorsi),
            'web.dmi.unict.it/docenti/uid.Yg=='     => Http::response($corso),
            '*'                                     => Http::response('', 404),
        ]);
    }

    private function fotoSalvata(string $docente, string $profilo): void
    {
        DocenteFoto::create([
            'docente'       => $docente,
            'nome'          => 'Nome Cognome',
            'foto_url'      => 'https://web.dmi.unict.it/foto_docenti/salvata.jpg',
            'profilo_url'   => $profilo,
            'sito'          => 'web.dmi.unict.it',
        ]);
    }

    /** @test */
    public function a_staff_profile_that_does_not_say_whose_it_is_comes_after_the_one_found_by_course(): void
    {
        $this->fakeRossi(self::profilo('/foto_docenti/altro.jpg'), self::profilo('/foto_docenti/5.jpg', 'Yg=='));
        $this->artisan('docenti:foto')->assertExitCode(0);
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/5.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function an_empty_staff_profile_does_not_hide_the_one_found_by_course(): void
    {
        $this->fakeRossi(self::profilo(null), self::profilo('/foto_docenti/5.jpg', 'Yg=='));
        $this->artisan('docenti:foto')->assertExitCode(0);
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/5.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function uses_the_staff_profile_when_the_one_found_by_course_has_no_photo(): void
    {
        $this->fakeRossi(self::profilo('/foto_docenti/7.jpg'), self::profilo(null));
        $this->artisan('docenti:foto')->assertExitCode(0);
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/7.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_name_alone_does_not_replace_a_stored_photo_when_a_course_page_fails(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://www.dieei.unict.it/docenti/m.rossi');
        $this->fakeRossi(self::profilo('/foto_docenti/altro.jpg', 'YQ=='), self::profilo('/foto_docenti/5.jpg', 'Yg=='), 503);
        $this->artisan('docenti:foto')->assertExitCode(0);
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/salvata.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_name_alone_does_not_replace_a_photo_of_another_site_in_a_run_limited_to_one(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://www.dieei.unict.it/docenti/uid.Yg==');
        $this->fakeRossi(self::profilo('/foto_docenti/altro.jpg'), self::profilo(null));
        $this->artisan('docenti:foto', ['--sito' => ['web.dmi.unict.it']])->assertExitCode(0);
        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/salvata.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_longer_name_does_not_replace_a_stored_photo_when_a_staff_list_fails(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://www.dieei.unict.it/docenti/mario.rossi');
        Http::fake([
            'web.dmi.unict.it/it/docenti'               => Http::response(self::elenco(['mario.luca.rossi' => 'Rossi Mario Luca'])),
            'web.dmi.unict.it/docenti/mario.luca.rossi' => Http::response(self::profilo('/foto_docenti/altro.jpg')),
            'web.dmi.unict.it/'                         => Http::response(''),
            'www.dieei.unict.it/'                       => Http::response(''),
            'www.dieei.unict.it/it/docenti'             => Http::response('', 503),
            '*'                                         => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/salvata.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_name_alone_does_not_replace_a_stored_photo_when_its_profile_fails(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://web.dmi.unict.it/docenti/mario.rossi');
        Http::fake([
            'web.dmi.unict.it/it/docenti'           => Http::response(self::elenco(['mario.rossi' => 'Rossi Mario'])),
            'web.dmi.unict.it/docenti/mario.rossi'  => Http::response('', 503),
            'web.dmi.unict.it/'                     => Http::response(''),
            'www.dieei.unict.it/'                   => Http::response(''),
            'www.dieei.unict.it/it/docenti'         => Http::response(self::elenco(['m.rossi' => 'Rossi Mario'])),
            'www.dieei.unict.it/docenti/m.rossi'    => Http::response(self::profilo('/foto_docenti/altro.jpg')),
            '*'                                     => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://web.dmi.unict.it/foto_docenti/salvata.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function a_kept_photo_is_still_checked_on_its_own_site(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://www.dieei.unict.it/docenti/m.rossi');
        Http::fake([
            'web.dmi.unict.it/'                     => Http::response('', 503),
            'web.dmi.unict.it/it/docenti'           => Http::response(self::elenco(['mario.rossi' => 'Rossi Mario'])),
            'web.dmi.unict.it/docenti/mario.rossi'  => Http::response(self::profilo('/foto_docenti/altro.jpg')),
            'www.dieei.unict.it/it/docenti'         => Http::response(self::elenco(['m.rossi' => 'Rossi Mario'])),
            'www.dieei.unict.it/docenti/m.rossi'    => Http::response(self::profilo('/foto_docenti/nuova.jpg')),
            '*'                                     => Http::response('', 404),
        ]);

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://www.dieei.unict.it/foto_docenti/nuova.jpg', DocenteFoto::find('mario-rossi')->foto_url);
    }

    /** @test */
    public function drops_a_photo_found_by_course_once_the_staff_profile_has_none(): void
    {
        $this->fotoSalvata('mario-rossi', 'https://web.dmi.unict.it/docenti/uid.Yg==');
        $this->fakeRossi(self::profilo(null, 'Yg=='), self::profilo(null, 'Yg=='));
        $this->artisan('docenti:foto')->assertExitCode(0);
        $this->assertNull(DocenteFoto::find('mario-rossi'));
    }

    /** @test */
    public function reads_the_law_department_site(): void
    {
        $siti = array_filter((require config_path('docenti.php'))['foto']['siti'], function (array $sito) {
            return $sito['base'] === 'https://www.lex.unict.it';
        });
        config(['docenti.foto.siti' => $siti]);

        $verify = null;
        Http::fake(function ($request, $options) use (&$verify) {
            $pagine = [
                'https://www.lex.unict.it/it/persone/rubrica-docenti-e-ricercatori' =>
                    '<table id="docenti"><tr><td><a href="/docenti/mario.rossi">Rossi Mario</a></td></tr><tr><td><a href="/docenti/dario.allegra">Allegra Dario</a></td></tr></table>',
                'https://www.lex.unict.it/docenti/mario.rossi' =>
                    '<h1>Mario Rossi</h1><div id="info_it"><div id="foto"><img src="/foto_docenti/rossi.jpg"/></div></div>',
                // blank image shown for who has no photo
                'https://www.lex.unict.it/docenti/dario.allegra' =>
                    '<h1>Dario Allegra</h1><div id="info_it"><div id="foto"><img src="/foto_persone/intero-bianco.png"/></div></div>',
            ];
            $verify = $options['verify'] ?? null;

            return Http::response($pagine[$request->url()] ?? '', isset($pagine[$request->url()]) ? 200 : 404);
        });

        $this->artisan('docenti:foto')->assertExitCode(0);

        $this->assertEquals('https://www.lex.unict.it/foto_docenti/rossi.jpg', DocenteFoto::find('mario-rossi')->foto_url);
        $this->assertNull(DocenteFoto::find('allegra-dario'));
        $this->assertFileExists($verify);
    }
}
