<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registra_e_recebe_token(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Luis',
            'email' => 'luis@teste.com',
            'password' => 'senha12345',
        ])
            ->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'email'], 'token']);
    }

    public function test_login_com_senha_errada_falha(): void
    {
        User::factory()->create(['email' => 'luis@teste.com', 'password' => 'senha12345']);

        $this->postJson('/api/login', [
            'email' => 'luis@teste.com',
            'password' => 'errada',
        ])->assertUnprocessable();
    }

    public function test_login_e_acessa_rota_protegida(): void
    {
        User::factory()->create(['email' => 'luis@teste.com', 'password' => 'senha12345']);

        $token = $this->postJson('/api/login', [
            'email' => 'luis@teste.com',
            'password' => 'senha12345',
        ])->assertOk()->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'luis@teste.com');
    }

    public function test_criar_produto_sem_token_retorna_401(): void
    {
        $this->postJson('/api/products', [])->assertUnauthorized();
    }
}