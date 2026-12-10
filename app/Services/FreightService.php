<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FreightService
{
    private const PESO_MINIMO_KG = 0.3;

    public function quote(string $cep, array $items): array
    {
        $cep = preg_replace('/\D/', '', $cep);
        $endereco = $this->buscarCep($cep);

        $quantities = collect($items)
            ->groupBy('variant_id')
            ->map(fn ($rows) => $rows->sum('quantity'));

        $variants = ProductVariant::whereIn('id', $quantities->keys())->get()->keyBy('id');

        // Peso de cada variação, nunca do produto pai
        $peso = $quantities->sum(fn ($quantity, $variantId) => $variants[$variantId]->weight_kg * $quantity);
        $pesoCobrado = max($peso, self::PESO_MINIMO_KG);

        [$base, $porKg, $prazo] = $this->tabela($endereco['uf']);

        return [
            'cep' => $cep,
            'cidade' => $endereco['localidade'],
            'uf' => $endereco['uf'],
            'peso_kg' => round($peso, 3),
            'peso_cobrado_kg' => round($pesoCobrado, 3),
            'valor' => round($base + $porKg * $pesoCobrado, 2),
            'prazo_dias' => $prazo,
        ];
    }

    private function buscarCep(string $cep): array
    {
        try {
            $response = Http::timeout(5)->acceptJson()->get("https://viacep.com.br/ws/{$cep}/json/");
        } catch (ConnectionException) {
            abort(503, 'Serviço de CEP indisponível. Tente novamente.');
        }

        if ($response->failed()) {
            abort(503, 'Serviço de CEP indisponível. Tente novamente.');
        }

        if ($response->json('erro')) {
            throw ValidationException::withMessages(['cep' => ['CEP não encontrado.']]);
        }

        return $response->json();
    }

    /**
     * @return array{0: float, 1: float, 2: int} [valor base, valor por kg, prazo em dias]
     */
    private function tabela(string $uf): array
    {
        return match (true) {
            $uf === 'SP' => [15.00, 2.00, 2],
            in_array($uf, ['RJ', 'MG', 'ES', 'PR', 'SC', 'RS']) => [22.00, 3.50, 4],
            default => [30.00, 5.00, 7],
        };
    }
}