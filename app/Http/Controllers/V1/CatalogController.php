<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class CatalogController extends Controller
{
    /**
     * Get paginated products with search and category filters.
     * Improved keyword-based search across Name, SKU, Category, and Brand.
     */
    public function index(Request $request)
    {
        $query = Product::active()
            ->withImage()
            ->withStock()
            ->with(['category', 'brand']);

        // Enhanced Keyword Search
        if ($request->filled('search')) {
            $keywords = explode(' ', trim($request->search));
            $query->where(function ($q) use ($keywords) {
                foreach ($keywords as $word) {
                    if (empty($word)) continue;
                    $q->where(function ($sub) use ($word) {
                        $sub->where('producto.denominacion', 'like', "%{$word}%")
                            ->orWhere('producto.codigo_producto', 'like', "%{$word}%")
                            ->orWhereHas('category', function ($cat) use ($word) {
                                $cat->where('clase', 'like', "%{$word}%");
                            })
                            ->orWhereHas('brand', function ($brand) use ($word) {
                                $brand->where('marca', 'like', "%{$word}%");
                            });
                    });
                }
            });
        }

        // Category Filter - Ignored if search is active to allow global search
        if ($request->filled('category_id') && !$request->filled('search')) {
            $query->where('clase_id', $request->category_id);
        }

        // Brand Filter - Ignored if search is active to allow global search
        if ($request->filled('brand_id') && !$request->filled('search')) {
            $query->where('marca_id', $request->brand_id);
        }

        // Price Range Filter
        if ($request->filled('min_price') || $request->filled('max_price')) {
            $query->whereHas('prices', function ($q) use ($request) {
                $q->where('esprincipal', 1);
                if ($request->filled('min_price')) {
                    $q->where('precioventa', '>=', $request->min_price);
                }
                if ($request->filled('max_price')) {
                    $q->where('precioventa', '<=', $request->max_price);
                }
            });
        }

        // Sorting Logic (Optimized popularity fetch with cache)
        $popularIds = Cache::remember('v1_catalog_popular_ids', 3600, function () {
            return DB::table('facturacion_detalle')
                ->select('producto_id', DB::raw('SUM(cantidad) as total_sold'))
                ->groupBy('producto_id')
                ->orderBy('total_sold', 'desc')
                ->limit(100)
                ->pluck('producto_id');
        });

        if ($popularIds->isNotEmpty()) {
            $query->orderByRaw("FIELD(producto_id, " . implode(',', $popularIds->toArray()) . ") DESC");
        }

        $query->orderBy('updated_at', 'desc');

        $products = $query->paginate($request->get('limit', 24));

        // Transform collection to match frontend expectations
        $products->getCollection()->transform(fn($p) => $this->transformProduct($p));

        return response()->json($products);
    }

    /**
     * Get single product details.
     */
    public function show($id)
    {
        $product = Product::active()
            ->withImage()
            ->withStock()
            ->with(['category', 'brand', 'prices', 'files'])
            ->find($id);

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        return response()->json($this->transformProduct($product, true));
    }

    /**
     * Get list of active categories.
     */
    public function categories()
    {
        $categories = Category::where('estado', 1)
            ->withCount(['products' => function ($q) {
                $q->active();
            }])
            ->having('products_count', '>', 0)
            ->orderByDesc('products_count')
            ->get()
            ->map(fn($c) => [
                'id' => $c->clase_id,
                'name' => $c->clase,
                'count' => $c->products_count
            ]);

        return response()->json($categories);
    }

    /**
     * Get list of active brands (manufacturers).
     */
    public function brands()
    {
        $brands = Brand::where('estado', 1)
            ->where('marca', '!=', 'OTROS')
            ->withCount(['products' => function ($q) {
                $q->active();
            }])
            ->having('products_count', '>', 0)
            ->orderByDesc('products_count')
            ->get()
            ->map(fn($b) => [
                'id' => $b->marca_id,
                'name' => $b->marca,
                'count' => $b->products_count
            ]);

        return response()->json($brands);
    }

    /**
     * Helper to format product data consistently.
     */
    private function transformProduct($product, $detailed = false)
    {
        // Get units/prices
        $prices = $product->prices;
        $mainPrice = $prices->firstWhere('esprincipal', 1) ?: $prices->first();

        $data = [
            'id' => $product->producto_id,
            'sku' => $product->codigo_producto,
            'name' => $product->denominacion,
            'image' => $product->image_url,
            'category_name' => $product->category->clase ?? 'General',
            'brand_name' => $product->brand->marca ?? null,
            'stock' => (float)($product->existencias ?? 0),
            'manage_stock' => (bool)$product->contabilizar,
            'main_price' => [
                'value' => (float)($mainPrice->precioventa ?? 0),
                'unit' => $mainPrice->unit_name ?? 'UND'
            ]
        ];

        if ($detailed) {
            $data['description'] = $product->descripcion ?: 'Sin descripción disponible.';
            $data['stock'] = (float)($product->existencias ?? 0);
            $data['manage_stock'] = (bool)$product->contabilizar;
            $data['units'] = $prices->map(fn($u) => [
                'unit' => $u->unit_name,
                'price' => (float)$u->precioventa,
                'is_main' => (bool)$u->esprincipal
            ]);

            // Gallery and Technical Files
            $files = $product->files;
            $gallery = [];
            if ($files) {
                for ($i = 1; $i <= 6; $i++) {
                    $prop = "imagen{$i}";
                    if (!empty($files->$prop)) {
                        $gallery[] = $files->$prop;
                    }
                }
                $data['tech_sheet'] = $files->ficha_tecnica;
            } else {
                // Fallback to main image if no files record
                if ($product->image_url) $gallery[] = $product->image_url;
                $data['tech_sheet'] = null;
            }
            $data['gallery'] = $gallery;
        }

        return $data;
    }
}
