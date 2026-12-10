<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index()
    {
        return Product::with('variants')->paginate(20);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.sku' => ['required', 'string', 'distinct', 'unique:product_variants,sku'],
            'variants.*.name' => ['required', 'string', 'max:255'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.weight_kg' => ['required', 'numeric', 'gt:0'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
        ]);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($data);
            $product->variants()->createMany($data['variants']);

            return $product;
        });

        return response()->json($product->load('variants'), 201);
    }

    public function show(Product $product)
    {
        return $product->load('variants');
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $product->update($data);

        return $product->load('variants');
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return response()->noContent();
    }
}