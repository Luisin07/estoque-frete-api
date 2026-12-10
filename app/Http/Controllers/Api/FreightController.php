<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FreightService;
use Illuminate\Http\Request;

class FreightController extends Controller
{
    public function quote(Request $request, FreightService $freight)
    {
        $data = $request->validate([
            'cep' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        return $freight->quote($data['cep'], $data['items']);
    }
}