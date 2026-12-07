<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Models\ColorFlavor;
use App\Models\Size;
use App\Models\Empaque;
use App\Traits\UploadsImages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\ColorFlavorProduct;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    use UploadsImages; // Trait para uploadImage y deleteImage

    private function imageUrl(?string $path): ?string
    {
        return $path ? Storage::url($path) : null;
    }

/*     private function format(Product $product): Product
    {
        $product->image_url = $this->imageUrl($product->image);
        $product->img_nutrition_url = $this->imageUrl($product->img_nutrition);
        return $product;
    } */
/**
 * ✅ Retorna un array ligero con solo los campos necesarios para el listado
 */
private function format(Product $product): array
{
    // ✅ Parsear flavor_ids de forma segura
    $flavorIds = $product->flavor_ids
            ? array_map('intval', explode(',', $product->flavor_ids))
            : [];
    $empaqueIds = $product->empaque_ids
        ? array_map('intval', explode(',', $product->empaque_ids))
        : [];

    $sizeIds = $product->size_ids
        ? array_map('intval', explode(',', $product->size_ids))
        : [];
    return [
        'id'                => $product->id,
        'name'              => $product->name,
        'slug'              => $product->slug,
        'sell_price'        => $product->sell_price,
        'image_url'         => $product->image,
        'img_nutrition_url' => $product->img_nutrition,
        'brand'             => ['name' => $product->brand?->name],
        'category'          => ['name' => $product->category?->name, 'slug' => $product->category?->slug],
        'has_offer'         => (bool) $product->has_offer,
        'min_price'         => $product->min_price,
        'max_price'         => $product->max_price,
        'sku_count'         => $product->skus_count,
        'flavor_ids'        => $flavorIds,
        'empaque_ids'       => $empaqueIds,
        'size_ids'          => $sizeIds,
    ];
}
/**
 * Formato ligero para listados (mostSaled, flashOffers, etc.)
 * Autocontenido: incluye sus propias subconsultas SQL
 */
private function formatSimple(Product $product): array
{
    // ✅ Calcular has_offer desde los SKUs cargados
    $hasOffer = $product->skus->contains(fn($sku) => $sku->offer && $sku->semaphore);

    // ✅ Calcular precio mínimo/máximo desde los SKUs (solo los activos)
    $activeSkus = $product->skus->filter(fn($sku) => $sku->semaphore);
    $minPrice = $activeSkus->min(fn($sku) => $sku->offer && $sku->offer_price > 0 ? $sku->offer_price : $sku->sell_price);
    $maxPrice = $activeSkus->max(fn($sku) => $sku->offer && $sku->offer_price > 0 ? $sku->offer_price : $sku->sell_price);

    return [
        'id'                => $product->id,
        'name'              => $product->name,
        'slug'              => $product->slug,
        'sell_price'        => $product->sell_price,
        'image_url'         => $product->image,
        'img_nutrition_url' => $product->img_nutrition,
        'brand'             => ['name' => $product->brand?->name],
        'category'          => ['name' => $product->category?->name, 'slug' => $product->category?->slug],
        'has_offer'         => $hasOffer,
        'min_price'         => $minPrice,
        'max_price'         => $maxPrice,
        'sku_count'         => $activeSkus->count(),
    ];
}
    public function index(Request $request)
    {
        $products = Product::with(['category', 'brand'])
            ->search($request->search) 
            ->orderBy('order')
            ->orderBy('name')
            ->paginate($request->get('per_page', 15));

        // Transformar cada producto para añadir las URLs
        $products->getCollection()->transform(fn($p) => $this->format($p));
        return response()->json($products);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'state'          => 'required|in:erase,public,programer,cancel',
            'category_id'    => 'nullable|exists:categories,id',
            'brand_id'       => 'nullable|exists:brands,id',
            'sell_price'     => 'nullable|numeric|min:0',
            'image'          => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,svg|max:2048',
            'img_nutrition'  => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,svg|max:2048',
        ]);

        try {
            $data['order'] = Product::max('order') + 1;
            if ($request->hasFile('image')) {
                $data['image'] = $this->uploadImage($request->file('image'), 'products');
            }
            if ($request->hasFile('img_nutrition')) {
                $data['img_nutrition'] = $this->uploadImage($request->file('img_nutrition'), 'products');
            }
            $product = Product::create($data);
            return response()->json($this->format($product), 201);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al crear: ' . $e->getMessage()], 500);
        }
    }

public function show(Product $product)
{
    // Cargar relaciones con ordenamiento
    $product->load([
        'category',
        'brand',
        'tags',
        'empaques',
        'sizes',
        'colorFlavors',
        'skus',
        'skus.images'
    ]);

    // Ordenar SKU según el orden de colores y luego por size_id
    $orderedColorIds = $product->colorFlavors->pluck('id')->toArray();
    $positionMap = array_flip($orderedColorIds);

    $sortedSkus = $product->skus->sortBy(function ($sku) use ($positionMap) {
        return [
            $positionMap[$sku->color_flavor_id] ?? PHP_INT_MAX,
            $sku->size_id
        ];
    })->values();

    $product->setRelation('skus', $sortedSkus);

    // Cargar relaciones anidadas del pivote con orden (ingredientes, aptitudes, trazas, octógonos)
    $product->colorFlavors->each(function ($colorFlavor) {
        $colorFlavor->pivot->load(['ingredients', 'aptitudes', 'traces', 'octogons']);
    });

        return response()->json([
        'id'              => $product->id,
        'name'            => $product->name,
        'slug'            => $product->slug,
        'description'     => $product->description,
        'state'           => $product->state,
        'category_id'     => $product->category_id,
        'brand_id'        => $product->brand_id,
        'code'            => $product->code,
        'sell_price'      => $product->sell_price,
        
        // URLs de imágenes (el frontend ya está preparado para leer 'image' o 'image_url')
        'image_url'           => $product->image,
        'img_nutrition'   => $product->img_nutrition,
        
        // Todas las relaciones cargadas
        'category'        => $product->category,
        'brand'           => $product->brand,
        'tags'            => $product->tags,
        'empaques'        => $product->empaques,
        'sizes'           => $product->sizes,
        'color_flavors'   => $product->colorFlavors, // Se serializará con pivot completo
        'skus'            => $product->skus,
    ]);
}

    public function update(Request $request, Product $product)
    {
        $data = $request->validate([
            'name'                => 'sometimes|string|max:255',
            'slug' => 'sometimes|nullable|string|max:255|unique:products,slug,' . $product->id,
            'description'         => 'nullable|string',
            'state'               => 'sometimes|in:erase,public,programer,cancel',
            'category_id'         => 'nullable|exists:categories,id',
            'brand_id'            => 'nullable|exists:brands,id',
            'sell_price'          => 'nullable|string',
            'image'               => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,svg|max:2048',
            'img_nutrition'       => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,svg|max:2048',
            'remove_image'        => 'sometimes|boolean',
            'remove_img_nutrition' => 'sometimes|boolean',
            'tag_ids'             => 'sometimes|string',
            'empaque_ids'         => 'sometimes|string', 
            'octogon_ids'        => 'sometimes|string',
            'size_ids' => 'sometimes|string',
            // 👇 Validación para color_flavor_ids
            'color_flavor_ids'    => 'sometimes|string',
        ]);

        try {
            // Manejo de imagen principal
            if ($request->boolean('remove_image') && $product->image) {
                $this->deleteImage($product->image);
                $product->image = null;
                $product->save();
            }
            if ($request->hasFile('image')) {
                if ($product->image) $this->deleteImage($product->image);
                $data['image'] = $this->uploadImage($request->file('image'), 'products');
            } else {
                unset($data['image']);
            }

            // Manejo de imagen nutricional
            if ($request->boolean('remove_img_nutrition') && $product->img_nutrition) {
                $this->deleteImage($product->img_nutrition);
                $product->img_nutrition = null;
                $product->save();
            }
            if ($request->hasFile('img_nutrition')) {
                if ($product->img_nutrition) $this->deleteImage($product->img_nutrition);
                $data['img_nutrition'] = $this->uploadImage($request->file('img_nutrition'), 'products');
            } else {
                unset($data['img_nutrition']);
            }

            $product->update($data);

        // Sincronizar etiquetas
        if ($request->filled('tag_ids')) {
            $tagData = json_decode($request->input('tag_ids'), true);
            if (is_array($tagData)) {
                $synced = [];
                foreach ($tagData as $item) {
                    $synced[$item['id']] = ['order' => $item['order']];
                }
                $product->tags()->sync($synced);
            }
        }

        // Sincronizar empaques
        if ($request->filled('empaque_ids')) {
            $empaqueIds = json_decode($request->input('empaque_ids'), true);
            if (is_array($empaqueIds)) {
                $synced = [];
                foreach ($empaqueIds as $item) {
                    $synced[$item['id']] = ['order' => $item['order']];
                }
                $product->empaques()->sync($synced);
            }
        }

        // Sincronizar tamaños
        if ($request->filled('size_ids')) {
            $sizeIds = json_decode($request->input('size_ids'), true);
            if (is_array($sizeIds)) {
                $synced = [];
                foreach ($sizeIds as $item) {
                    $synced[$item['id']] = ['order' => $item['order']];
                }
                $product->sizes()->sync($synced);
            }
        }

        // Sincronizar colores/sabores CON ORDEN
        if ($request->filled('color_flavor_ids')) {
            $colorFlavorIds = json_decode($request->input('color_flavor_ids'), true);
            if (is_array($colorFlavorIds)) {
                $orderedIds = [];
                foreach ($colorFlavorIds as $index => $id) {
                    $orderedIds[$id] = ['order' => $index];
                }
                $product->colorFlavors()->sync($orderedIds);
            }
        }
        //
        // 🔥 GENERAR SKU automáticamente después de sincronizar colores y tamaños
        $product->load(['colorFlavors', 'sizes']);
        $this->syncSkus($product);
        // Procesar variantes (ingredientes, aptitudes, trazas, octógonos)
        if ($request->has('variants')) {
            $variantsData = json_decode($request->input('variants'), true);
            if (!is_array($variantsData)) {
                throw new \Exception('Formato de variantes inválido');
            }

            $pivots = ColorFlavorProduct::where('product_id', $product->id)->get()->keyBy('color_flavor_id');

            foreach ($variantsData as $variantData) {
                $colorFlavorId = $variantData['color_flavor_id'] ?? null;
                if (!$colorFlavorId || !isset($pivots[$colorFlavorId])) {
                    continue;
                }
                $pivot = $pivots[$colorFlavorId];

                // Ingredientes
                if (isset($variantData['ingredient_ids']) && is_array($variantData['ingredient_ids'])) {
                    $synced = [];
                    foreach ($variantData['ingredient_ids'] as $item) {
                        $synced[$item['id']] = ['order' => $item['order']];
                    }
                    \Log::info('Syncing ingredients', $synced);
                    $pivot->ingredients()->sync($synced);
                }

                // Aptitudes
                if (isset($variantData['aptitude_ids']) && is_array($variantData['aptitude_ids'])) {
                    $synced = [];
                    foreach ($variantData['aptitude_ids'] as $item) {
                        $synced[$item['id']] = ['order' => $item['order']];
                    }
                    \Log::info('Syncing aptitudes', $synced);
                    $pivot->aptitudes()->sync($synced);
                }

                // Trazas
                if (isset($variantData['trace_ids']) && is_array($variantData['trace_ids'])) {
                    $synced = [];
                    foreach ($variantData['trace_ids'] as $item) {
                        $synced[$item['id']] = ['order' => $item['order']];
                    }
                    \Log::info('Syncing traces', $synced);
                    $pivot->traces()->sync($synced);
                }

                // Octógonos
                if (isset($variantData['octogon_ids']) && is_array($variantData['octogon_ids'])) {
                    $synced = [];
                    foreach ($variantData['octogon_ids'] as $item) {
                        $synced[$item['id']] = ['order' => $item['order']];
                    }
                    \Log::info('Syncing octogons', $synced);
                    $pivot->octogons()->sync($synced);
                }
            }
        }
        //
        //
            // =========================================================================
            // 👇 CÁLCULO Y ACTUALIZACIÓN DEL RANGO DE PRECIOS (sell_price)
            // =========================================================================
            
            // 1. Recargamos los SKUs para tener los datos más frescos tras syncSkus/variantes
            $product->load('skus');

            // 2. Calculamos el "precio efectivo" de cada SKU
            $effectivePrices = $product->skus->map(function ($sku) {
                // Si tiene oferta activa Y el precio de oferta es mayor a 0, usamos ese.
                // De lo contrario, usamos el precio normal.
                $isOfferActive = $sku->offer && (float) $sku->offer_price > 0;
                $price = $isOfferActive ? (float) $sku->offer_price : (float) $sku->sell_price;
                
                // Retornamos el precio solo si es mayor a 0 (ignoramos SKUs sin precio definido)
                return $price > 0 ? $price : null;
            })->filter()->values(); // filter() elimina los null, values() reindexa la colección

            // 3. Generamos el string "MIN - MAX" si hay precios válidos
            if ($effectivePrices->isNotEmpty()) {
                $minPrice = $effectivePrices->min();
                $maxPrice = $effectivePrices->max();

                // Detalle de UX: Si todos los SKUs tienen el mismo precio, no mostramos rango
                if ($minPrice === $maxPrice) {
                    $priceRange = number_format($minPrice, 2, '.', '');
                } else {
                    $priceRange = number_format($minPrice, 2, '.', '') . ' - ' . number_format($maxPrice, 2, '.', '');
                }
                
                // Actualizamos el campo en la base de datos
                $product->update(['sell_price' => $priceRange]);
            } else {
                // Si ningún SKU tiene precio > 0, lo dejamos nulo
                $product->update(['sell_price' => null]);
            }
            // =========================================================================
            return response()->json($this->format($product->fresh()));
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al actualizar: ' . $e->getMessage()], 500);
        }
    }
    public function destroy(Product $product)
    {
        try {
            // Eliminar imágenes físicas
            if ($product->image) $this->deleteImage($product->image);
            if ($product->img_nutrition) $this->deleteImage($product->img_nutrition);

            // Eliminar relaciones polimórficas (taggables)
            $product->tags()->detach();

            // Empaques: cascade ya las elimina, pero por claridad:
            $product->empaques()->detach();
            // Tamaños: cascade ya laselimina, pero por Claridad:
            $product->sizes()->detach();
            // Colores: cascade ya las elimina, pero por claridad:
            $product->colorFlavors()->detach(); // 👈 Añadir esta línea
            // Eliminar producto
            $product->delete();

            return response()->json(['message' => 'Producto eliminado correctamente']);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al eliminar: ' . $e->getMessage()], 500);
        }
    }

    public function reorder(Request $request)
    {
        // ✅ 1. Validamos que recibimos 'id' (el que se mueve) y 'target_id' (el destino)
        $request->validate([
            'id' => 'required|exists:products,id',
            'target_id' => 'required|exists:products,id|different:id',
        ]);

        try {
            $product = Product::find($request->id);
            $target = Product::find($request->target_id);

            $oldOrder = $product->order;
            $newOrder = $target->order;

            // Si por alguna razón ya tienen el mismo orden, no hacemos nada
            if ($oldOrder === $newOrder) {
                return response()->json(['message' => 'Orden sin cambios']);
            }

            // ✅ 2. Usamos una transacción para garantizar que la base de datos no se corrompa
            DB::transaction(function () use ($product, $oldOrder, $newOrder) {
                if ($newOrder > $oldOrder) {
                    // Se mueve hacia ABAJO: 
                    // Los elementos que estaban en el medio SUBEN una posición (su orden disminuye)
                    Product::whereBetween('order', [$oldOrder + 1, $newOrder])
                        ->decrement('order');
                } else {
                    // Se mueve hacia ARRIBA: 
                    // Los elementos que estaban en el medio BAJAN una posición (su orden aumenta)
                    Product::whereBetween('order', [$newOrder, $oldOrder - 1])
                        ->increment('order');
                }
                
                // ✅ 3. Finalmente, asignamos el nuevo orden al producto que el usuario arrastró
                $product->update(['order' => $newOrder]);
            });

            return response()->json(['message' => 'Orden actualizado correctamente (efecto empujar)']);
            
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al reordenar: ' . $e->getMessage()], 500);
        }
    }

private function syncSkus(Product $product): void
{
    $product->load(['brand', 'colorFlavors', 'sizes', 'empaques']);

    $colorFlavorIds = $product->colorFlavors->pluck('id')->toArray();
    $sizeIds = $product->sizes->pluck('id')->toArray();
    $empaqueIds = $product->empaques->pluck('id')->toArray();

    // Si no hay colores o tamaños, eliminar todos los SKU
    if (empty($colorFlavorIds) || empty($sizeIds)) {
        $product->skus()->delete();
        return;
    }

    // Si no hay empaques, generamos SKU sin empaque (empaque_id = null)
    if (empty($empaqueIds)) {
        $empaqueIds = [null];
    }

    $brandCode = $product->brand->code ?? '';
    $productCode = $product->code ?? '';

    // Obtener todos los objetos de empaque (para código y nombre)
    $empaquesMap = $product->empaques->keyBy('id');

    // Generar todas las combinaciones: color × size × empaque
    $combinations = [];
    foreach ($colorFlavorIds as $cfId) {
        foreach ($sizeIds as $sId) {
            foreach ($empaqueIds as $eId) {
                $key = $cfId . '_' . $sId . '_' . ($eId ?? 'null');
                $combinations[] = [
                    'color_flavor_id' => $cfId,
                    'size_id' => $sId,
                    'empaque_id' => $eId,
                    'key' => $key,
                ];
            }
        }
    }

    // Obtener SKU existentes indexados por clave compuesta (incluyendo empaque)
    $existingSkus = $product->skus->keyBy(function ($sku) {
        return $sku->color_flavor_id . '_' . $sku->size_id . '_' . ($sku->empaque_id ?? 'null');
    });

    $toCreate = [];
    foreach ($combinations as $combo) {
        $key = $combo['key'];
        if (!isset($existingSkus[$key])) {
            $colorFlavor = ColorFlavor::find($combo['color_flavor_id']);
            $size = Size::find($combo['size_id']);
            $empaque = $combo['empaque_id'] ? $empaquesMap[$combo['empaque_id']] ?? null : null;

            $colorCode = $colorFlavor?->code ?? 'COL_' . $combo['color_flavor_id'];
            $sizeCode = $size?->code ?? 'SIZ_' . $combo['size_id'];
            $empaqueCode = $empaque?->code ?? '';

            $code = $this->generateSkuCode($product, $colorCode, $sizeCode, $empaqueCode);
            $name = $this->generateSkuName($product, $colorFlavor, $size, $empaque);

            $toCreate[] = [
                'product_id' => $product->id,
                'color_flavor_id' => $combo['color_flavor_id'],
                'size_id' => $combo['size_id'],
                'empaque_id' => $combo['empaque_id'],
                'code' => $code,
                'name' => $name,
                'sell_price' => 0,
                'stock' => 0,
                'offer' => false,
            ];
        }
    }

    // Eliminar SKU obsoletos (los que ya no están en las combinaciones actuales)
    $keysToKeep = collect($combinations)->pluck('key')->toArray();
    foreach ($product->skus as $sku) {
        $key = $sku->color_flavor_id . '_' . $sku->size_id . '_' . ($sku->empaque_id ?? 'null');
        if (!in_array($key, $keysToKeep)) {
            $sku->delete();
        }
    }

    // Crear los nuevos SKU
    if (!empty($toCreate)) {
        $product->skus()->createMany($toCreate);
    }
}
private function generateSkuCode(Product $product, string $colorCode, string $sizeCode, string $empaqueCode): string
{
    $brandCode = $product->brand->code ?? '';
    $productCode = $product->code ?? '';
    // Ejemplo: "EW0001" + "RD" + "B" + "XL" + "_9" = "EW0001RDBXL_9"
    return $brandCode . $productCode . $colorCode . $empaqueCode . $sizeCode;
}
private function generateSkuName(Product $product, ColorFlavor $colorFlavor, Size $size,?Empaque $empaque = null): string
{
    return $product->name . ' ' . $size->name . ' ' . $colorFlavor->name . ' en ' . $empaque->name;
}

/* Por Categoría para tienda SHOP */
public function shop(Request $request)
{
    $category = null;
    $categoryBreadcrumb = [];

    // ============================================================
    // 1. QUERY PRINCIPAL DE PRODUCTOS
    // ============================================================
    $query = Product::query()
        ->select('id', 'name', 'slug', 'sell_price', 'image', 'img_nutrition', 'brand_id', 'category_id')
        ->with([
            'category:id,name,slug',
            'brand:id,name,order',
        ])
        ->withExists([
            'skus as has_offer' => fn($q) => $q->where('offer', true)->where('semaphore', true)
        ])
        ->withCount('skus')
        ->selectRaw('(SELECT MIN(CASE WHEN offer = 1 AND offer_price > 0 THEN offer_price ELSE sell_price END) FROM product_skus WHERE product_skus.product_id = products.id AND semaphore = 1) as min_price')
        ->selectRaw('(SELECT MAX(CASE WHEN offer = 1 AND offer_price > 0 THEN offer_price ELSE sell_price END) FROM product_skus WHERE product_skus.product_id = products.id AND semaphore = 1) as max_price')
        ->selectRaw('(SELECT GROUP_CONCAT(DISTINCT color_flavor_id) FROM product_skus WHERE product_skus.product_id = products.id AND semaphore = 1) as flavor_ids')
        ->selectRaw('(SELECT GROUP_CONCAT(DISTINCT empaque_id) FROM product_skus WHERE product_skus.product_id = products.id AND semaphore = 1 AND empaque_id IS NOT NULL) as empaque_ids')
        ->selectRaw('(SELECT GROUP_CONCAT(DISTINCT size_id) FROM product_skus WHERE product_skus.product_id = products.id AND semaphore = 1) as size_ids')
        
        ->where('state', 'public')
        ->orderBy('order')
        ->orderBy('name');

    // ============================================================
    // 2. FILTRO POR CATEGORÍA
    // ============================================================
    if ($request->has('categoria')) {
        $categorySlugs = (array) $request->input('categoria');
        $categories = Category::whereIn('slug', $categorySlugs)->get();

        if ($categories->isNotEmpty()) {
            $allCategoryIds = [];

            foreach ($categories as $cat) {
                $descendantIds = $this->getCategoryIdsWithDescendants($cat);
                $allCategoryIds = array_merge($allCategoryIds, $descendantIds);

                if (empty($categoryBreadcrumb)) {
                    $categoryBreadcrumb = $cat->getBreadcrumb();
                }
            }

            $allCategoryIds = array_unique($allCategoryIds);
            $query->whereIn('category_id', $allCategoryIds);
            $category = $categories->first();
        } else {
            return response()->json([
                'data'    => [],
                'total'   => 0,
                'message' => 'Categoría no encontrada',
            ], 404);
        }
    }

    // ============================================================
    // 3. BÚSQUEDA Y ORDENAMIENTO
    // ============================================================
    if ($request->has('search')) {
        $query->search($request->input('search'));
    }

    $order = $request->input('order', '');
    if ($order === 'asc')      $query->orderBy('name', 'asc');
    elseif ($order === 'desc') $query->orderBy('name', 'desc');
    elseif ($order === 'price') $query->orderBy('sell_price', 'asc');

    // ============================================================
    // 4. EJECUTAR QUERY DE PRODUCTOS
    // ============================================================
    $products  = $query->get();
    $formatted = $products->map(fn($p) => $this->format($p));

    // ============================================================
    // 5. CONTEO OPTIMIZADO DE CATEGORÍAS
    // ============================================================
    $productCounts = Product::selectRaw('category_id, COUNT(*) as count')
        ->where('state', 'public')
        ->groupBy('category_id')
        ->pluck('count', 'category_id')
        ->toArray();

    $allCategoriesRaw = Category::with('children.children')
        ->select('id', 'name', 'slug', 'parent_id', 'level')
        ->orderBy('name')
        ->get();

    $countWithDescendants = function ($cat) use ($productCounts) {
        $ids = $this->getCategoryIdsWithDescendants($cat);
        $count = 0;
        foreach ($ids as $id) {
            $count += ($productCounts[$id] ?? 0);
        }
        return $count;
    };

    if (!$request->has('categoria')) {
        $availableCategories = $allCategoriesRaw
            ->where('level', 0)
            ->map(fn($cat) => [
                'id'        => $cat->id,
                'name'      => $cat->name,
                'slug'      => $cat->slug,
                'parent_id' => $cat->parent_id,
                'count'     => $countWithDescendants($cat),
            ])
            ->values();
    } else {
        $parentIds = $categories->pluck('id')->toArray();
        $availableCategories = $allCategoriesRaw
            ->filter(fn($cat) => in_array($cat->parent_id, $parentIds))
            ->map(fn($cat) => [
                'id'        => $cat->id,
                'name'      => $cat->name,
                'slug'      => $cat->slug,
                'parent_id' => $cat->parent_id,
                'count'     => $countWithDescendants($cat),
            ])
            ->values();
    }

    $allCategories = $allCategoriesRaw
        ->map(fn($cat) => [
            'id'        => $cat->id,
            'slug'      => $cat->slug,
            'parent_id' => $cat->parent_id,
        ])
        ->values();

    // ============================================================
    // 6. ✅ SABORES DISPONIBLES (FILTRADOS POR PRODUCTOS DEL RESULTADO)
    // ============================================================
    $productIds = $products->pluck('id')->toArray();

    $availableFlavors = \DB::table('color_flavor as cf')
        ->join('product_skus as ps', 'cf.id', '=', 'ps.color_flavor_id')
        ->whereIn('ps.product_id', $productIds) // ✅ Solo productos del resultado
        ->where('ps.semaphore', true)
        ->select('cf.id', 'cf.name', 'cf.hex', 'cf.code', \DB::raw('COUNT(DISTINCT ps.product_id) as count'))
        ->groupBy('cf.id', 'cf.name', 'cf.hex', 'cf.code')
        ->orderBy('cf.name')
        ->get();
    // ============================================================
    // 7. EMPAQUES DISPONIBLES (FILTRADOS POR PRODUCTOS DEL RESULTADO)
    // ============================================================
    $availableEmpaques = \DB::table('empaques as e')
        ->join('product_skus as ps', 'e.id', '=', 'ps.empaque_id')
        ->whereIn('ps.product_id', $productIds)
        ->where('ps.semaphore', true)
        ->whereNotNull('ps.empaque_id')
        ->select('e.id', 'e.name', 'e.code', \DB::raw('COUNT(DISTINCT ps.product_id) as count'))
        ->groupBy('e.id', 'e.name', 'e.code')
        ->orderBy('e.name')
        ->get();

    // ============================================================
    // 8. TAMAÑOS DISPONIBLES (FILTRADOS POR PRODUCTOS DEL RESULTADO)
    // ============================================================
    $availableSizes = \DB::table('sizes as s')
        ->join('product_skus as ps', 's.id', '=', 'ps.size_id')
        ->whereIn('ps.product_id', $productIds)
        ->where('ps.semaphore', true)
        ->select('s.id', 's.name', 's.code', 's.tipo_unidad', \DB::raw('COUNT(DISTINCT ps.product_id) as count'))
        ->groupBy('s.id', 's.name', 's.code', 's.tipo_unidad')
        ->orderBy('s.name')
        ->get();
    // ============================================================
    // 9. RESPUESTA FINAL
    // ============================================================
    return response()->json([
        'data'                 => $formatted,
        'total'                => $formatted->count(),
        'category_name'        => $category->name ?? null,
        'category_breadcrumb'  => $categoryBreadcrumb,
        'available_categories' => $availableCategories,
        'all_categories'       => $allCategories,
        'available_flavors'    => $availableFlavors,
        'available_empaques'   => $availableEmpaques,
        'available_sizes'      => $availableSizes,
    ]);
}

/* Productos más vendidos */
public function mostSaled(Request $request)
{
    // 1. Definir cuántos productos traer (por defecto 8)
    $limit = $request->input('limit', 8);

    // 2. Consulta usando subconsulta (Evita el error 1055 de MySQL)
    $topProducts = Product::select('products.*')
        // Subconsulta que suma la cantidad para CADA producto individualmente
        ->selectRaw('(SELECT COALESCE(SUM(quantity), 0) FROM sale_order_details WHERE sale_order_details.product_id = products.id) as total_sold')
        
        // ⚠️ OPCIONAL PERO RECOMENDADO: Si tus órdenes tienen estado, filtra solo las completadas/pagadas
        // Descomenta y ajusta 'status' y 'completed' según tu tabla sale_orders
        // ->selectRaw('(SELECT COALESCE(SUM(sale_order_details.quantity), 0) FROM sale_order_details INNER JOIN sale_orders ON sale_order_details.sale_order_id = sale_orders.id WHERE sale_order_details.product_id = products.id AND sale_orders.status = "completed") as total_sold')

        // Ordenamos de mayor a menor cantidad vendida
        ->orderByDesc('total_sold')
        
        // Limitamos los resultados
        ->limit($limit)
        
        // Cargamos las relaciones necesarias para tu método format()
        ->with(['brand', 'category', 'skus'])
        ->get();

    // 3. Formatear la respuesta
    $topProducts->transform(fn($p) => $this->formatSimple($p));

    return response()->json([
        'data' => $topProducts,
        'total' => $topProducts->count(),
        'message' => 'Productos más vendidos obtenidos exitosamente'
    ]);
}
/* Productos en Oferta Flash */
public function flashOffers(Request $request)
{
    $limit = $request->input('limit', 10);

    $products = Product::where('state', 'public')
        // 1. Filtra: Solo productos que tengan AL MENOS un SKU con offer = true
        ->whereHas('skus', function ($query) {
            $query->where('offer', true);
        })
        // 2. Eager Load: Trae SOLO los SKUs que tienen oferta, más marca y categoría
        ->with([
            'skus' => function ($query) {
                $query->where('offer', true); // 👈 La clave: filtra la relación
            },
            'brand',
            'category'
        ])
        // 3. Ordena por el atributo 'order'
        ->orderBy('order')
        // 4. Limita la cantidad para el carrusel
        ->limit($limit)
        ->get();

    // 5. Formatea la respuesta con tu método existente
    $products->transform(fn($p) => $this->format($p));

    return response()->json([
        'data' => $products,
        'total' => $products->count(),
        'message' => 'Ofertas flash obtenidas exitosamente'
    ]);
}
/**
 * Obtener IDs de categoría y todos sus descendientes (niveles 1 y 2)
 */
private function getCategoryIdsWithDescendants(Category $category): array
{
    $ids = [$category->id];
    foreach ($category->children as $child) {
        $ids[] = $child->id;
        foreach ($child->children as $grandchild) {
            $ids[] = $grandchild->id;
        }
    }
    return $ids;
}
}