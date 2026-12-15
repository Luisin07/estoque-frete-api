<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        return Order::with('items')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(20);
    }

    public function store(Request $request, OrderService $orders)
    {
        $key = $request->header('Idempotency-Key');

        if (! $key || strlen($key) > 100) {
            return response()->json([
                'message' => 'Envie o header Idempotency-Key (até 100 caracteres).',
            ], 400);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        [$order, $created] = $orders->place($request->user(), $key, $data['items']);

        return response()->json($order, $created ? 201 : 200);
    }

    // ===== BLOCO 1: cancela_pedido (idempotente, devolve estoque uma vez) =====
    public function cancel(Request $request, int $order, OrderService $orders)
    {
        return response()->json($orders->cancel($request->user(), $order));
    }
}