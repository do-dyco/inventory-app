<?php
// Run: php tests/return-decimal-check.php (isolated SQLite).
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\{StockController, StockDistributionController, StockReturnController};
use App\Models\{Product, StockBalance, StockDistribution, StockDistributionItem, StockMovement, StockReturn, Unit, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, DB};
use Illuminate\Validation\ValidationException;

config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:']);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$user = User::factory()->create(['role' => 'superadmin']);
auth()->setUser($user);
$unit = Unit::create(['code' => 'kg', 'name' => 'Kilogram']);
$product = Product::create(['sku' => 'DEC', 'name' => 'Decimal stock', 'unit_id' => $unit->id, 'minimum_stock' => 0.125]);
if ((float) $product->fresh()->minimum_stock !== 0.125) {
    throw new RuntimeException('minimum_stock is not decimal');
}
$balance = StockBalance::create(['product_id' => $product->id, 'quantity' => 2]);
$controller = new StockDistributionController;
$store = function (array $items) use ($controller, $user) {
    $request = Request::create('/distribusi', 'POST', ['user_id' => $user->id, 'distribution_date' => today()->toDateString(), 'items' => $items]);
    $request->setUserResolver(fn () => $user);
    $controller->store($request);
};
$store([['product_id' => $product->id, 'quantity' => '0.75']]);
$line = StockDistributionItem::firstOrFail();
$distribution = $line->stockDistribution;
if ((float) $line->quantity !== 0.75 || (float) $balance->fresh()->quantity !== 1.25) {
    throw new RuntimeException('Decimal distribution did not reconcile');
}
$returnRequest = function (array $data) use ($user) {
    $request = Request::create('/pengembalian', 'POST', $data);
    $request->setUserResolver(fn () => $user);
    return $request;
};
$storeReturn = fn ($quantity) => (new StockReturnController)->store($returnRequest(['stock_distribution_id' => $distribution->id, 'items' => [['stock_distribution_item_id' => $line->id, 'quantity' => $quantity]]]));
$storeReturn('0.25');
try {
    $storeReturn('0.501');
    throw new RuntimeException('Return exceeded distribution quantity');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    if ($e->getStatusCode() !== 422) {
        throw $e;
    }
}
$storeReturn('0.5');
if ((float) $line->fresh()->returned_quantity !== 0.75 || (float) $balance->fresh()->quantity !== 2.0) {
    throw new RuntimeException('Fractional returns did not reconcile');
}
echo "PASS: decimal minimum_stock, distribution, over-return guard, and exact-limit return reconcile stock and ledger.\n";
$stockController = new StockController;
$stockRequest = function (array $data) use ($user) {
    $request = Request::create('/stok', 'POST', $data);
    $request->setUserResolver(fn () => $user);
    return $request;
};
$stockController->storeIn($stockRequest(['product_id' => $product->id, 'quantity' => '1.25']));
try {
    $stockController->storeIn($stockRequest(['product_id' => $product->id, 'quantity' => 1.2501]));
    throw new RuntimeException('Overprecision accepted');
} catch (ValidationException) {
    // rejected before writes
}
$stockController->storeAdjustment($stockRequest(['product_id' => $product->id, 'quantity' => '0.5', 'type' => 'out', 'notes' => 'waste']));
if ((float) $balance->fresh()->quantity !== 2.75 || (float) StockMovement::latest('id')->firstOrFail()->quantity !== 0.5) {
    throw new RuntimeException('Decimal stock in and adjustment did not reconcile');
}
echo "PASS: decimal stock-in, precision validation, and adjustment reconcile stock and ledger.\n";
