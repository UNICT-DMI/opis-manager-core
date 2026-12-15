<?php

namespace Tests\Feature\Controllers\Auth;

use App\User;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AuthenticationControllerTest extends TestCase
{   
    use RefreshDatabase; 

    #[Test]
    public function user_can_retrieve_jwt_with_credentials(): void
    {
        $user = User::factory()->create(); 

        $response = $this->call('POST', '/api/auth/login', [
            'email'     => $user->email, 
            'password'  => 'Password33' // factory std password
        ]);

        $response->assertStatus(200); 
        $response->assertJsonStructure(['access_token', 'token_type', 'expires_in']); 
    }

    #[Test]
    public function user_cannot_retrieve_jwt_with_invalid_credentials(): void
    {
        $user = User::factory()->create(); 

        $response = $this->call('POST', '/api/auth/login', [
            'email'     => $user->email, 
            'password'  => 'Password22' // not the factory std password
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED); 
    }

    #[Test]
    public function user_can_refresh_token(): void
    {
        $user = User::factory()->create(); 

        $token = auth()->login($user);

        $response = $this->call('POST', '/api/auth/refresh', ['token' => $token]);

        $response->assertStatus(200); 
        $response->assertJsonStructure(['access_token', 'token_type', 'expires_in']);
    }

    #[Test]
    public function token_is_invalidated_after_refresh(): void
    {
        $user = User::factory()->create(); 

        $token = auth()->login($user); 
        
        $response = $this->call('POST', '/api/auth/refresh', ['token' => $token]);

        $this->assertFalse(JWTAuth::check($token)); 
    }

    #[Test]
    public function user_can_logout(): void
    {
        $user = User::factory()->create(); 

        $token = auth()->login($user); 

        $response = $this->call('POST', '/api/auth/logout', ['token' => $token]);

        $response->assertStatus(200); 
    }

    #[Test]
    public function token_is_invalidated_after_logout(): void
    {
        $user = User::factory()->create(); 

        $token = auth()->login($user); 

        $response = $this->call('POST', '/api/auth/logout', ['token' => $token]);

        $this->assertFalse(JWTAuth::check($token));
    }

    #[Test]
    public function authenticated_user_can_retrieve_its_informations(): void
    {
        $user = User::factory()->create();

        $token = auth()->login($user); 

        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token,])
            ->json('GET', '/api/auth/me');

        $response->assertStatus(200)
            ->assertJson($user->toArray()); 
    }
}
