<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{StockReturn, StockBalance, StockMovement, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
function check($ok, $msg) { if (!$ok) throw new RuntimeException($msg); echo "PASS: $msg\n"; }
DB::beginTransaction();
try {
    $return = StockReturn::has('items')->firstOrFail();
    $item = $return->items()->firstOrFail();
    $distItem = $item->stockDistributionItem;
    $balance = StockBalance::where('product_id', $item->product_id)->firstOrFail();
    $qty = $item->quantity; $stock = $balance->quantity; $returned = $distItem->returned_quantity;
    $user = User::where('role', 'superadmin')->firstOrFail();
    $controller = new App\Http\Controllers\StockReturnController;
    $send = function ($quantity) use ($controller, $return, $item, $user) {
        $request = Request::create('/pengembalian/' . $return->id, 'PUT', ['return_date' => $return->return_date->toDateString(), 'items' => [['id' => $item->id, 'quantity' => $quantity]]]);
        $request->setUserResolver(fn() => $user);
        $controller->update($request, $return);
    };
    $send($qty + 1);
    check((float) $balance->fresh()->quantity === (float) $stock + 1 && (float) $distItem->fresh()->returned_quantity === (float) $returned + 1, 'Increase updates warehouse and distributed return total');
    $send($qty);
    check((float) $balance->fresh()->quantity === (float) $stock && (float) $distItem->fresh()->returned_quantity === (float) $returned, 'Decrease reverses only delta');
    $newDate = $return->return_date->copy()->subDay()->toDateString();
    $count = StockMovement::count();
    $request = Request::create('/pengembalian/' . $return->id, 'PUT', ['return_date' => $newDate, 'items' => [['id' => $item->id, 'quantity' => $qty]]]);
    $request->setUserResolver(fn() => $user);
    $controller->update($request, $return);
    check($return->fresh()->return_date->toDateString() === $newDate && StockMovement::count() === $count, 'Date-only edit saves date without stock movements');
    try { $send($distItem->quantity + 1); throw new RuntimeException('Over-return accepted'); }
    catch (ValidationException $e) { check(StockMovement::count() === $count && (float) $balance->fresh()->quantity === (float) $stock, 'Over-return rejected without partial writes'); }
    $balance->adjust(-$stock);
    try { $send(0); throw new RuntimeException('Negative stock accepted'); }
    catch (ValidationException $e) { check((float) $balance->fresh()->quantity === 0.0 && (float) $item->fresh()->quantity === (float) $qty, 'Return decrease cannot create negative warehouse stock'); }
} finally { DB::rollBack(); }
echo "All writes rolled back.\n";
