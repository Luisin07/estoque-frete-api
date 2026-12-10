<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_cria_produto_com_variacoes(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Camiseta Básica',
            'variants' => [
                ['sku' => 'CAM-P', 'name' => 'P', 'price' => 49.90, 'weight_kg' => 0.2, 'stock' => 10],
                ['sku' => 'CAM-G', 'name' => 'G', 'price' => 54.90, 'weight_kg' => 0.3, 'stock' => 5],
            ],
        ]);

        $response->assertCreated()->assertJsonCount(2, 'variants');
        $this->assertDatabaseHas('product_variants', ['sku' => 'CAM-G', 'stock' => 5]);
    }

    public function test_nao_aceita_sku_repetido(): void
    {
        $payload = [
            'name' => 'Caneca',
            'variants' => [
                ['sku' => 'CAN-01', 'name' => 'Branca', 'price' => 30, 'weight_kg' => 0.4, 'stock' => 3],
            ],
        ];

        $this->postJson('/api/products', $payload)->assertCreated();
        $this->postJson('/api/products', $payload)->assertUnprocessable();
    }
}