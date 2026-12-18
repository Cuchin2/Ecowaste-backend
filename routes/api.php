<?php

use App\Http\Controllers\Api\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\ImageController;
use App\Models\User;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RegisterController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\PruebaController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\SizeController;
use App\Http\Controllers\Api\ColorFlavorController;
use App\Http\Controllers\Api\EmpaqueController;
use App\Http\Controllers\Api\SpecialController;
use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\AptitudeController;
use App\Http\Controllers\Api\DietController;
use App\Http\Controllers\Api\TraceController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\OctogonController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductSkuController;
use App\Http\Controllers\Api\ProductSkuImageController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\WishlistController;
use App\Http\Controllers\Api\WishlistItemController ;
/* use App\Http\Controllers\Api\WishlistShareController; */
use App\Http\Controllers\Api\ColorFlavorTypeController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\ShippingController;
use App\Http\Controllers\Api\SaleOrderController;
use App\Http\Controllers\Api\AdminSaleOrderController;
use App\Models\ProductSku;
/**
 * RUTA PROTEGIDA POR SANCTUM
 */
Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    return $request->user();
});

/**
 * SOCIALITE: GOOGLE LOGIN 2
 * Estas rutas deben ir en `web.php`, pero si insistes en dejarlas en `api.php`, debes forzar la sesión.
 */
Route::middleware(['web'])->group(function () {

    Route::get('/auth/google/redirect', function () {
        return Socialite::driver('google')->redirect();
    });

    Route::get('/auth/google/callback', function () {
        // ❗ Usa stateless() si aún recibes InvalidStateException solo en desarrollo
        $googleUser = Socialite::driver('google')->stateless()->user();

        $user = User::updateOrCreate(
            ['email' => $googleUser->getEmail()],
            [
                'name' => $googleUser->getName(),
                'avatar' => $googleUser->getAvatar(),
                'email_verified_at' => now(),
            ]
        );

        Auth::login($user, remember: true);

        return redirect(config('app.frontend_url') . '/auth/google/success');
    });

});
Route::get('/images', [ImageController::class, 'index']);
Route::middleware('auth:sanctum')->group(function () {

    Route::post('/images', [ImageController::class, 'store']);
    Route::post('/images/order', [ImageController::class, 'updateOrder']);
    Route::post('/images/{id}', [ImageController::class, 'update']);
    Route::delete('/images/{id}', [ImageController::class, 'destroy']);
    // Aquí puedes agregar más rutas protegidas
    // Route::get('/images', [ImageController::class, 'index']);
    // Route::delete('/images/{id}', [ImageController::class, 'destroy']);
});

Route::get('/hola', function () {
    return response()->json([
        'mensaje' => 'hola prueba de backend'
    ]);
});



Route::post('/login', [AuthController::class,'login']);

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class,'logout']);
    Route::put('/avatar', [AvatarController::class, 'update']);
    Route::get('/user', [AuthController::class,'user']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::get('/profile', [ProfileController::class, 'show']);
    // Direcciones
    Route::apiResource('addresses', AddressController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::patch('addresses/{address}/default', [AddressController::class, 'setDefault']);
    // Categorías
    Route::patch('/categories/reorder', [CategoryController::class, 'reorder']);
    Route::apiResource('categories', CategoryController::class);
    // Marcas
    Route::patch('brands/reorder', [BrandController::class, 'reorder']);
    Route::patch('/brands/{brand}/active', [BrandController::class, 'updateActive']);
    Route::apiResource('brands', BrandController::class);
    // Tallas
    Route::get('sizes/tipos-unidad', [SizeController::class, 'tiposUnidad']);
    Route::patch('/sizes/reorder', [SizeController::class, 'reorder']);  
    Route::apiResource('sizes', SizeController::class);
    // Color / Sabor
    Route::patch('/color-flavor/reorder', [ColorFlavorController::class, 'reorder']);
    Route::apiResource('color-flavor', ColorFlavorController::class);
    Route::patch('color-flavor-types/reorder', [ColorFlavorTypeController::class, 'reorder']);
    Route::apiResource('color-flavor-types', ColorFlavorTypeController::class)->only(['index', 'store', 'update', 'destroy']);

    // Empaques
    Route::patch('/empaques/reorder', [EmpaqueController::class, 'reorder']);
    Route::apiResource('empaques', EmpaqueController::class);
    // Especial
    Route::patch('specials/reorder', [SpecialController::class, 'reorder']);
    Route::apiResource('specials', SpecialController::class);
    // Ingredientes
    Route::patch('/ingredients/reorder', [IngredientController::class, 'reorder']);
    Route::apiResource('ingredients', IngredientController::class)->except('index');
    // Aptitudes
    Route::patch('aptitudes/reorder', [AptitudeController::class, 'reorder']);
    Route::apiResource('aptitudes', AptitudeController::class)->except('index');
    // Dieta
    Route::patch('diets/reorder', [DietController::class, 'reorder']);
    Route::apiResource('diets', DietController::class);
    // Trazas
    Route::get('traces/tipos', [TraceController::class, 'tipos']);
    Route::apiResource('traces', TraceController::class)->except('index');
    // Tags
    Route::apiResource('tags', TagController::class);
    // Octogonos o Sellos
    Route::patch('octogons/reorder', [OctogonController::class, 'reorder']);
    Route::apiResource('octogons', OctogonController::class)->except('index');
    // Productos
    Route::patch('products/reorder', [ProductController::class, 'reorder']);
    Route::apiResource('products', ProductController::class);
    // Sku
    Route::prefix('products')->group(function () {
        Route::put('/{product}/skus/{sku}', [ProductSkuController::class, 'update']);
        Route::delete('/{product}/skus/{sku}', [ProductSkuController::class, 'destroy']);
    });
    Route::prefix('products/skus')->group(function () {
        Route::get('{sku}/images', [ProductSkuImageController::class, 'index']);
        Route::post('{sku}/images', [ProductSkuImageController::class, 'store']);
        Route::put('{sku}/images/reorder', [ProductSkuImageController::class, 'updateOrder']);
        Route::delete('{sku}/images/{image}', [ProductSkuImageController::class, 'destroy']);
    });
    // Carrito 🛒
    Route::prefix('cart')->group(function () {
        Route::get('/', [CartController::class, 'index']);
        Route::post('/items', [CartController::class, 'addItem']);
        Route::patch('/items/{itemId}', [CartController::class, 'updateItem']);
        Route::delete('/items/{itemId}', [CartController::class, 'removeItem']);
        Route::delete('/clear', [CartController::class, 'clear']);
        Route::post('/sync', [CartController::class, 'sync']); // sincronizar carrito local
    });

    // ============================================================
    // 1. RUTAS PARA GESTIONAR LISTAS (WISHLISTS)
    // ============================================================
    Route::prefix('wishlists')->group(function () {
        // Obtener todas las listas del usuario
        Route::get('/', [WishlistController::class, 'index']);
        
        // Crear una nueva lista
        Route::post('/', [WishlistController::class, 'store']);
        
        // Ver/actualizar/eliminar una lista específica
        Route::get('/{wishlist}', [WishlistController::class, 'show']);
        Route::put('/{wishlist}', [WishlistController::class, 'update']);
        Route::delete('/{wishlist}', [WishlistController::class, 'destroy']);
        
        // Establecer lista por defecto
        Route::patch('/{wishlist}/set-default', [WishlistController::class, 'setDefault']);
        
        // Reordenar listas (drag & drop)
        Route::post('/reorder', [WishlistController::class, 'reorder']);

        // Mover toda la lista al carrito
        Route::post('/{wishlist}/move-all-to-cart', [WishlistController::class, 'moveAllToCart']);

    });

    // ============================================================
    // 2. RUTAS PARA GESTIONAR ÍTEMS DENTRO DE UNA LISTA
    // ============================================================
    Route::prefix('wishlists/{wishlist}/items')->group(function () {
        // Obtener items de una lista específica
        Route::get('/', [WishlistItemController::class, 'index']);
        
        // Añadir un item a esta lista
        Route::post('/', [WishlistItemController::class, 'store']);
        
        // Actualizar/eliminar un item específico
        Route::put('/{item}', [WishlistItemController::class, 'update']);
        Route::delete('/{item}', [WishlistItemController::class, 'destroy']);
        
        // Mover item a otra lista
        Route::post('/{item}/move', [WishlistItemController::class, 'move']);
        
        // Mover item al carrito (individual)
        Route::post('/{item}/move-to-cart', [WishlistItemController::class, 'moveToCart']);
        // ✅ NUEVA: Mover múltiples items al carrito (seleccionados)
        Route::post('/move-multiple-to-cart', [WishlistItemController::class, 'moveMultipleToCart']);
        // Reordenar items dentro de la lista
        Route::post('/reorder', [WishlistItemController::class, 'reorder']);
    });

    // ============================================================
    // 3. (OPCIONAL) RUTAS PARA COMPARTIR LISTAS
    // ============================================================
/*     Route::prefix('wishlists/{wishlist}/shares')->group(function () {
        Route::get('/', [WishlistShareController::class, 'index']);
        Route::post('/', [WishlistShareController::class, 'store']);
        Route::delete('/{share}', [WishlistShareController::class, 'destroy']);
    }); */
    // =============================================================
    // RUTAS - TABLA SHIPPING (ENVIOS)
    // ============================================================
    Route::post('shippings/reorder', [ShippingController::class, 'reorder']);
    // RUTA acceder al método de nevio seleccionado del usuario
    Route::get('/sale-orders/current', [SaleOrderController::class, 'current']);
    // RUTA de asignación del método de envio a la orden del usuario
    Route::post('/shippings/assign-to-order', [ShippingController::class, 'assignToOrder']);
    Route::apiResource('shippings', ShippingController::class);
    // =============================================================
    // RUTAS - DEL CHECKOUT
    // ============================================================
    Route::post('/checkout', [CheckoutController::class, 'create']);
    Route::get('/current', [CheckoutController::class, 'current']);
    // PAGO EXITOSO
    Route::post('/sale-orders/finalize', [SaleOrderController::class, 'finalizeOrder']);
    // MOSTRAR LAS COMPRAS DEL USUARIO
    Route::get('/sale-orders', [SaleOrderController::class, 'index']);

    // RUTAS PARA GESTIONAR LAS VENTAS EN EL DASHBOARD
        // Listar todas las ventas
        Route::get('/sales', [AdminSaleOrderController::class, 'index']);
        
        // Ver detalle de una venta
        Route::get('/sales/{orderId}', [AdminSaleOrderController::class, 'show']);
        
        // Cambiar estado de una venta
        Route::patch('/sales/{orderId}/status', [AdminSaleOrderController::class, 'updateStatus']);
        
        // Estadísticas (opcional)
        Route::get('/sales/statistics', [AdminSaleOrderController::class, 'statistics']);
    });
// Rutas públicas
Route::get('/products-shop/{product}', [ProductSkuController::class, 'show']);
Route::get('/shop', [ProductController::class, 'shop']);
Route::post('/register', [RegisterController::class, 'register']);
Route::get('/categoriespublic', [CategoryController::class, 'publicIndex']);
Route::get('categories-flat', [CategoryController::class, 'flat']); // opcional
Route::get('traces', [TraceController::class, 'index']);
Route::get('aptitudes', [AptitudeController::class, 'index']);
Route::get('octogons', [OctogonController::class,'index']);
Route::get('ingredients', [IngredientController::class, 'index']);
Route::get('/product-skus', [ProductSkuController::class, 'getByIds']);
// 👇 2. Define la ruta para los productos más vendidos
Route::get('/most-saled', [ProductController::class, 'mostSaled']);
// 👇 3. Define la ruta para los productos con ofertas
Route::get('/flash-offers', [ProductController::class, 'flashOffers']);
// Ruta para las marcas activas para tienda
Route::get('/brandsactive', [BrandController::class, 'publicActive']);
/* Route::get('/pruebas/backend', [PruebaController::class, 'index']); */
/* Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    
}); */
/* Rutas para las localidades */
Route::prefix('locations')->group(function () {
    Route::get('/countries', [LocationController::class, 'getCountries']);
    Route::get('/states/{countryCode}', [LocationController::class, 'getStates']);
    Route::get('/cities/{stateId}', [LocationController::class, 'getCities']);
    Route::get('/districts/{cityId}', [LocationController::class, 'getDistricts']);
});