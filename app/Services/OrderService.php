<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /**
     * Cria o pedido e baixa o estoque uma única vez por chave de idempotência.
     *
     * @return array{0: Order, 1: bool} [pedido, foi criado agora]
     */
    public function place(User $user, string $idempotencyKey, array $items): array
    {
        $existing = $this->find($user, $idempotencyKey);

        if ($existing) {
            return [$existing, false];
        }

        try {
            $order = DB::transaction(function () use ($user, $idempotencyKey, $items) {
                // Soma as quantidades caso a mesma variação venha repetida
                $quantities = collect($items)
                    ->groupBy('variant_id')
                    ->map(fn ($rows) => $rows->sum('quantity'));

                // Trava as linhas de estoque até o fim da transação
                $variants = ProductVariant::whereIn('id', $quantities->keys())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($quantities as $variantId => $quantity) {
                    $variant = $variants[$variantId];

                    if ($variant->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => ["Estoque insuficiente para {$variant->sku}: disponível {$variant->stock}, pedido {$quantity}."],
                        ]);
                    }
                }

                $order = Order::create([
                    'user_id' => $user->id,
                    'idempotency_key' => $idempotencyKey,
                    'total' => 0,
                ]);

                $total = 0;

                foreach ($quantities as $variantId => $quantity) {
                    $variant = $variants[$variantId];
                    $variant->decrement('stock', $quantity);

                    $order->items()->create([
                        'product_variant_id' => $variantId,
                        'quantity' => $quantity,
                        'unit_price' => $variant->price,
                    ]);

                    $total += $variant->price * $quantity;
                }

                $order->update(['total' => round($total, 2)]);

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            // Duas requisições com a mesma chave chegaram juntas: a outra venceu
            return [$this->find($user, $idempotencyKey), false];
        }

        return [$order->load('items.variant:id,sku'), true];
    }

    public function cancel(User $user, int $orderId): Order
    {
        return DB::transaction(function () use ($user, $orderId) {
            // ===== BLOCO 1: trava_pedido (impede devolução dupla simultânea) =====
            $order = Order::where('user_id', $user->id)
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            // ===== BLOCO 2: ja_cancelado (idempotente, não devolve de novo) =====
            if ($order->isCancelled()) {
                return $order->load('items.variant:id,sku');
            }

            // ===== BLOCO 3: devolve_estoque_e_marca_cancelado =====
            foreach ($order->items as $item) {
                ProductVariant::whereKey($item->product_variant_id)
                    ->increment('stock', $item->quantity);
            }

            $order->update(['status' => Order::STATUS_CANCELLED]);

            return $order->load('items.variant:id,sku');
        });
    }

    private function find(User $user, string $idempotencyKey): ?Order
    {
        return Order::with('items.variant:id,sku')
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }
}