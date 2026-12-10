<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreightTest extends TestCase
{
    use RefreshDatabase;

    private function fakeViaCep(string $uf = 'SP'): void
    {
        Http::fake([
            'viacep.com.br/*' => Http::response(['localidade' => 'Cidade Teste', 'uf' => $uf]),
        ]);
    }

    private function criarCamiseta(): array
    {
        $product = Product::create(['name' => 'Camiseta']);

        $p = $product->variants()->create(['sku' => 'CAM-P', 'name' => 'P', 'price' => 40, 'weight_kg' => 0.2, 'stock' => 10]);
        $g = $product->variants()->create(['sku' => 'CAM-G', 'name' => 'G', 'price' => 45, 'weight_kg' => 1.5, 'stock' => 10]);

        return [$p, $g];
    }

    public function test_usa_o_peso_da_variacao_e_nao_do_produto(): void
    {
        $this->fakeViaCep('SP');
        [$p, $g] = $this->criarCamiseta();

        // 2 camisetas G = 3 kg -> 15 + 2 x 3 = 21
        $this->postJson('/api/freight/quote', [
            'cep' => '03656-010',
            'items' => [['variant_id' => $g->id, 'quantity' => 2]],
        ])
            ->assertOk()
            ->assertJsonPath('peso_kg', 3)
            ->assertJsonPath('valor', 21);

        // 1 camiseta P = 0,2 kg, cobrado o mínimo de 0,3 kg -> 15 + 2 x 0,3 = 15,60
        $this->postJson('/api/freight/quote', [
            'cep' => '03656-010',
            'items' => [['variant_id' => $p->id, 'quantity' => 1]],
        ])
            ->assertOk()
            ->assertJsonPath('peso_cobrado_kg', 0.3)
            ->assertJsonPath('valor', 15.6);
    }

    public function test_preco_e_prazo_mudam_por_regiao(): void
    {
        $this->fakeViaCep('BA');
        [, $g] = $this->criarCamiseta();

        // 3 kg para BA -> 30 + 5 x 3 = 45, prazo 7 dias
        $this->postJson('/api/freight/quote', [
            'cep' => '40010-000',
            'items' => [['variant_id' => $g->id, 'quantity' => 2]],
        ])
            ->assertOk()
            ->assertJsonPath('valor', 45)
            ->assertJsonPath('prazo_dias', 7);
    }

    public function test_cep_inexistente_retorna_422(): void
    {
        Http::fake(['viacep.com.br/*' => Http::response(['erro' => true])]);
        [$p] = $this->criarCamiseta();

        $this->postJson('/api/freight/quote', [
            'cep' => '99999-999',
            'items' => [['variant_id' => $p->id, 'quantity' => 1]],
        ])->assertUnprocessable();
    }

    public function test_viacep_fora_do_ar_retorna_503(): void
    {
        Http::fake(['viacep.com.br/*' => Http::response(null, 500)]);
        [$p] = $this->criarCamiseta();

        $this->postJson('/api/freight/quote', [
            'cep' => '03656-010',
            'items' => [['variant_id' => $p->id, 'quantity' => 1]],
        ])->assertStatus(503);
    }
}