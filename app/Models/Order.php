<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'idempotency_key', 'total', 'status'])]
class Order extends Model
{
    // ===== BLOCO 1: status_do_pedido (padrão já aparece na resposta) =====
    public const STATUS_PLACED = 'placed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $attributes = [
        'status' => self::STATUS_PLACED,
    ];

    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}