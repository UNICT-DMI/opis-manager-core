<?php

namespace Tests\Feature\Controllers\Auth;

use App\User;
use Tests\TestCase;
use App\Models\Domanda;
use App\Models\CorsoDiStudi;
use App\Models\Dipartimento;
use Illuminate\Testing\TestResponse;
use Database\Seeders\StandardWeightSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password33';

    private const PESI = '[
        {"id":1,  "peso":0.6, "gruppo":"V1"},
        {"id":2,  "peso":0.4, "gruppo":"V1"},
        {"id":4,  "peso":0.1, "gruppo":"V2"},
        {"id":5,  "peso":0.3, "gruppo":"V2"},
        {"id":9,  "peso":0.3, "gruppo":"V2"},
        {"id":10, "peso":0.3, "gruppo":"V2"},
        {"id":3,  "peso":0.1, "gruppo":"V3"},
        {"id":6,  "peso":0.5, "gruppo":"V3"},
        {"id":7,  "peso":0.4, "gruppo":"V3"}
    ]';

    public function test_users_cannot_be_created_through_the_api(): void
    {
        $this->json('POST', '/api/auth/signup', [
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'email' => 'mario.rossi@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertNotFound();

        $this->assertSame(0, User::count());
    }

    public function test_protected_routes_reject_anonymous_requests(): void
    {
        $this->seed(StandardWeightSeeder::class);
        $cds = $this->createCds();

        $routes = [
            ['POST', '/api/auth/logout', []],
            ['POST', '/api/auth/refresh', []],
            ['GET', '/api/auth/me', []],
            ['GET', '/api/user', []],
            ['PUT', '/api/v2/domande', ['pesi_domande' => self::PESI]],
            ['PUT', '/api/v2/domande/1', ['peso_standard' => 0.1]],
            ['PUT', '/api/v2/domande/1', ['peso_standard' => 0.9]],
            ['PUT', '/api/v2/cds/with-id/' . $cds->id, ['scostamento_media' => 1]],
        ];

        foreach ($routes as [$method, $uri, $data]) {
            $this->json($method, $uri, $data)->assertUnauthorized();
            // a client that does not ask for JSON, such as curl
            $this->call($method, $uri, $data)->assertUnauthorized();
        }

        $this->assertEquals(0.7, Domanda::find(1)->peso_standard);
        $this->assertEquals(20, $cds->fresh()->scostamento_media);
    }

    public function test_logged_in_user_can_update_weights_and_course_settings(): void
    {
        $this->seed(StandardWeightSeeder::class);
        $cds = $this->createCds();
        $token = $this->loginAndGetToken();

        $this->withToken($token);

        $this->json('PUT', '/api/v2/domande', ['pesi_domande' => self::PESI])->assertOk();
        $this->assertEquals(0.6, Domanda::find(1)->peso_standard);

        $this->json('PUT', '/api/v2/domande/1', ['peso_standard' => 0.5])->assertOk();
        $this->assertEquals(0.5, Domanda::find(1)->peso_standard);

        $this->json('PUT', '/api/v2/cds/with-id/' . $cds->id, ['scostamento_media' => 30])->assertOk();
        $this->assertEquals(30, $cds->fresh()->scostamento_media);
    }

    public function test_logged_in_user_can_log_out(): void
    {
        $token = $this->loginAndGetToken();

        $this->requestWithToken('POST', '/api/auth/logout', $token)->assertOk();
        $this->requestWithToken('GET', '/api/auth/me', $token)->assertUnauthorized();
    }

    public function test_expired_token_can_only_be_refreshed(): void
    {
        $token = $this->loginAndGetToken();

        $this->travel(config('jwt.ttl') + 1)->minutes();

        $this->requestWithToken('GET', '/api/auth/me', $token)->assertUnauthorized();

        $this->forgetToken();
        $newToken = $this->json('POST', '/api/auth/refresh', ['token' => $token])
            ->assertOk()
            ->json('access_token');

        $this->requestWithToken('GET', '/api/auth/me', $newToken)->assertOk();
    }

    public function test_invalid_or_already_refreshed_tokens_cannot_be_refreshed(): void
    {
        $token = $this->loginAndGetToken();

        $this->requestWithToken('POST', '/api/auth/refresh', $token)->assertOk();
        $this->requestWithToken('POST', '/api/auth/refresh', $token)->assertUnauthorized();
        $this->requestWithToken('POST', '/api/auth/refresh', 'not-a-token')->assertUnauthorized();
    }

    private function createCds(): CorsoDiStudi
    {
        $dipartimento = Dipartimento::create([
            'unict_id' => 1,
            'nome' => 'Dipartimento',
            'anno_accademico' => '2019/2020',
        ]);

        return CorsoDiStudi::create([
            'unict_id' => 1,
            'nome' => 'Corso',
            'classe' => 'L-31',
            'anno_accademico' => '2019/2020',
            'id_dipartimento' => $dipartimento->id,
        ])->fresh();
    }

    private function loginAndGetToken(): string
    {
        $user = User::create([
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'email' => 'mario.rossi@example.com',
            'password' => self::PASSWORD,
        ]);

        $token = $this->json('POST', '/api/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertOk()->json('access_token');

        $this->forgetToken();

        return $token;
    }

    private function requestWithToken(string $method, string $uri, string $token): TestResponse
    {
        $this->forgetToken();

        return $this->json($method, $uri, [], ['Authorization' => 'Bearer ' . $token]);
    }

    /**
     * The guard and the JWT service keep the user and the token between two requests of
     * the same test, which does not happen between real requests.
     */
    private function forgetToken(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->app['tymon.jwt.auth']->unsetToken();
    }
}
