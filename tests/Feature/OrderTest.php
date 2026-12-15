<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    private function variante(int $estoque = 10): ProductVariant
    {
        $product = Product::create(['name' => 'Camiseta']);

        return $product->variants()->create([
            'sku' => 'CAM-M',
            'name' => 'M',
            'price' => 50,
            'weight_kg' => 0.25,
            'stock' => $estoque,
        ]);
    }

    public function test_cria_pedido_e_baixa_estoque(): void
    {
        $variante = $this->variante(10);

        $this->withHeader('Idempotency-Key', 'pedido-1')
            ->postJson('/api/orders', ['items' => [['variant_id' => $variante->id, 'quantity' => 3]]])
            ->assertCreated()
            ->assertJsonPath('total', '150.00');

        $this->assertSame(7, $variante->fresh()->stock);
    }

    public function test_mesma_chave_nao_desconta_em_dobro(): void
    {
        $variante = $this->variante(10);
        $payload = ['items' => [['variant_id' => $variante->id, 'quantity' => 2]]];

        $this->withHeader('Idempotency-Key', 'pedido-repetido')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $this->withHeader('Idempotency-Key', 'pedido-repetido')
            ->postJson('/api/orders', $payload)
            ->assertOk();

        $this->assertSame(8, $variante->fresh()->stock);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_estoque_insuficiente_nao_altera_nada(): void
    {
        $variante = $this->variante(1);

        $this->withHeader('Idempotency-Key', 'pedido-grande')
            ->postJson('/api/orders', ['items' => [['variant_id' => $variante->id, 'quantity' => 5]]])
            ->assertUnprocessable();

        $this->assertSame(1, $variante->fresh()->stock);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_sem_chave_de_idempotencia_retorna_400(): void
    {
        $variante = $this->variante();

        $this->postJson('/api/orders', ['items' => [['variant_id' => $variante->id, 'quantity' => 1]]])
            ->assertStatus(400);
    }

    // ===== BLOCO 1: cancelamento_e_resposta (rota usada pela API Java) =====
    private function criarPedido(ProductVariant $variante, int $quantidade, string $chave): array
    {
        return $this->withHeader('Idempotency-Key', $chave)
            ->postJson('/api/orders', ['items' => [['variant_id' => $variante->id, 'quantity' => $quantidade]]])
            ->assertCreated()
            ->json();
    }

    public function test_resposta_traz_status_e_sku(): void
    {
        $variante = $this->variante(10);

        $this->withHeader('Idempotency-Key', 'pedido-sku')
            ->postJson('/api/orders', ['items' => [['variant_id' => $variante->id, 'quantity' => 1]]])
            ->assertCreated()
            ->assertJsonPath('status', 'placed')
            ->assertJsonPath('items.0.variant.sku', 'CAM-M');
    }

    public function test_cancelar_devolve_estoque(): void
    {
        $variante = $this->variante(10);
        $pedido = $this->criarPedido($variante, 3, 'pedido-cancelar');

        $this->postJson("/api/orders/{$pedido['id']}/cancel")
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame(10, $variante->fresh()->stock);
    }

    public function test_cancelar_duas_vezes_devolve_uma_vez_so(): void
    {
        $variante = $this->variante(10);
        $pedido = $this->criarPedido($variante, 3, 'pedido-cancelar-duas-vezes');

        $this->postJson("/api/orders/{$pedido['id']}/cancel")->assertOk();
        $this->postJson("/api/orders/{$pedido['id']}/cancel")->assertOk();

        $this->assertSame(10, $variante->fresh()->stock);
    }

    public function test_nao_cancela_pedido_de_outro_usuario(): void
    {
        $variante = $this->variante(10);
        $pedido = $this->criarPedido($variante, 3, 'pedido-de-outro');

        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/orders/{$pedido['id']}/cancel")->assertNotFound();

        $this->assertSame(7, $variante->fresh()->stock);
    }
}