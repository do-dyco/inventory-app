<?php
// Run: php tests/return-decimal-check.php (isolated SQLite).
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\StockReturnController;
use App\Models\{Product, StockBalance, StockDistribution, StockMovement, StockReturn, Unit, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, DB};
use Illuminate\Validation\ValidationException;

config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:']);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$user = User::factory()->create(['role' => 'superadmin']);
$unit = Unit::create(['code' => 'kg', 'name' => 'Kilogram']);
$product = Product::create(['sku' => 'DEC', 'name' => 'Decimal stock', 'unit_id' => $unit->id]);
$balance = StockBalance::create(['product_id' => $product->id, 'quantity' => 2]);
$distribution = StockDistribution::create(['distribution_number' => 'DEC', 'user_id' => $user->id, 'distribution_date' => today(), 'created_by' => $user->id]);
$line = $distribution->items()->create(['product_id' => $product->id, 'quantity' => 1]);
$controller = new StockReturnController;
$request = function (array $data) use ($user) {
    $request = Request::create('/pengembalian', 'POST', $data);
    $request->setUserResolver(fn () => $user);
    return $request;
};
foreach (['0.333', '0.667'] as $quantity) {
    $controller->store($request(['stock_distribution_id' => $distribution->id, 'items' => [['stock_distribution_item_id' => $line->id, 'quantity' => $quantity]]]));
}
$return = StockReturn::oldest('id')->firstOrFail();
$item = $return->items()->firstOrFail();
$edit = fn ($quantity) => $controller->update($request(['items' => [['id' => $item->id, 'quantity' => $quantity]]]), $return);
try {
    $edit('0.3331');
    throw new RuntimeException('Accepted more than three decimal places');
} catch (ValidationException) {
    // Input is rejected before writes.
}
$edit('0');
if ((float) $item->fresh()->quantity !== 0.0 || round((float) $line->fresh()->returned_quantity, 3) !== 0.667 || round((float) $balance->fresh()->quantity, 3) !== 2.667 || (float) StockMovement::latest('id')->firstOrFail()->quantity !== 0.333) {
    throw new RuntimeException('Fractional return did not reconcile');
}
echo "PASS: decimal create, exact distribution limit, precision validation, and edit to zero reconcile stock and ledger.\n";
