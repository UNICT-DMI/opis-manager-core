<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\Request;
use App\Http\Requests\LoginRequest;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Tymon\JWTAuth\Exceptions\JWTException;
use Symfony\Component\HttpFoundation\Response;

class AuthenticationController extends Controller
{  
    
    public function __construct()
    {
        // refresh also accepts expired tokens, which auth:api would reject
        $this->middleware('auth:api', ['except' => ['login', 'refresh']]); 
    }

    /**
     * Autentica l'utente e ritorna il token jwt
     *
     * @param  mixed $request
     * @return Response
     */
    public function login (LoginRequest $request): Response 
    {
        $credentials = $request->only(['email', 'password']); 

        if (! $token = Auth::attempt($credentials)) {
            return response()->json([], Response::HTTP_UNAUTHORIZED); 
        }

        return $this->respondWithToken($token);
    }

    /** 
     * Torna un token rinfrescato (expires_time resettato) 
     * ed invalida il precedente
     *
     * @return Response
     */
    public function refresh(): Response
    {
        try {
            $token = auth()->refresh();
        } catch (JWTException $e) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->respondWithToken($token);
    }

   /**
    * Invalida il token jwt
    *
    * @return Response
    */
   public function logout(): Response
   {
       auth()->logout(); 

       return response()->json([], Response::HTTP_OK); 
   }

   /**
    * Ritorna le informazioni relative all'utente autenticato
    *
    * @return Response 
    */
    public function user(): Response
    {
        return response()->json(auth()->user()); 
    }

    /**
     * Get the token array structure.
     *
     * @param  string $token
     *
     * @return Response 
     */
    protected function respondWithToken($token): Response 
    {
        return response()->json([
            'access_token'  => $token,
            'token_type'    => 'bearer',
            'expires_in'    => auth()->factory()->getTTL() * 60
        ]);
    }
}
