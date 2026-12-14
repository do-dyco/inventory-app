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
$storeReturn = fn ($quantity, $date) => (new StockReturnController)->store($returnRequest([
    'stock_distribution_id' => $distribution->id,
    'return_date' => $date,
    'items' => [['stock_distribution_item_id' => $line->id, 'quantity' => $quantity]],
]));
$backdated = today()->subDays(3)->toDateString();
$storeReturn('0.25', $backdated);
try {
    $storeReturn('0.25', '2026-02-30');
    throw new RuntimeException('Invalid return date accepted');
} catch (ValidationException $e) {
    if (! isset($e->errors()['return_date'])) {
        throw $e;
    }
}
$backReturn = StockReturn::latest('id')->firstOrFail();
if ($backReturn->return_date->toDateString() !== $backdated
    || ! str_starts_with($backReturn->return_number, 'RET-'.str_replace('-', '', $backdated).'-')) {
    throw new RuntimeException('Backdated return date not stored on header and reflected in return number');
}
try {
    $storeReturn('0.501', $backdated);
    throw new RuntimeException('Return exceeded distribution quantity');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    if ($e->getStatusCode() !== 422) {
        throw $e;
    }
}
$user->update(['role' => 'user']);
$userDate = today()->subDay()->toDateString();
$storeReturn('0.5', $userDate);
if (StockReturn::latest('id')->firstOrFail()->return_date->toDateString() !== $userDate) {
    throw new RuntimeException('Regular user return date was not saved');
}
if ((float) $line->fresh()->returned_quantity !== 0.75 || (float) $balance->fresh()->quantity !== 2.0) {
    throw new RuntimeException('Fractional returns did not reconcile');
}
$user->update(['role' => 'superadmin']);
echo "PASS: return dates for both roles, over-return guard, and decimal stock reconciliation.\n";
$branch = \App\Models\Branch::create(['code' => 'PDF', 'name' => 'Cabang PDF']);
$user->update(['branch_id' => $branch->id]);
foreach ([[$userDate, $branch->id, 'income-match'], [$backdated, $branch->id, 'income-wrong-date'], [$userDate, null, 'income-wrong-branch']] as [$date, $branchId, $notes]) {
    \App\Models\DailyIncome::create(['income_date' => $date, 'user_id' => $user->id, 'branch_id' => $branchId, 'amount' => 12000, 'notes' => $notes]);
}
$reports = new \App\Http\Controllers\ReportController;
$filters = ['start_date' => $userDate, 'end_date' => $userDate, 'branch_id' => $branch->id];
$pdfRequest = fn (array $params) => Request::create('/laporan/report/pdf', 'GET', $params);
$incomeRes = $reports->pendapatanPdf($pdfRequest($filters));
$returnRes = $reports->pengembalianPdf($pdfRequest($filters));
foreach (['pendapatan' => $incomeRes, 'pengembalian' => $returnRes] as $report => $res) {
    if (! str_starts_with($res->getContent(), '%PDF')
        || $res->headers->get('Content-Type') !== 'application/pdf'
        || ! str_contains($res->headers->get('Content-Disposition'), "laporan-{$report}.pdf")) {
        throw new RuntimeException("{$report} report is not served as a real PDF");
    }
}
[$_, $incomes, , $summary, $branchName] = (new ReflectionMethod($reports, 'pendapatanData'))->invoke($reports, $pdfRequest($filters));
if ($incomes->count() !== 1 || $incomes->first()->notes !== 'income-match'
    || (float) $summary['revenue'] !== 12000.0 || $branchName !== 'Cabang PDF') {
    throw new RuntimeException('Income report data does not match the selected filters');
}
[, $returns,] = (new ReflectionMethod($reports, 'pengembalianData'))->invoke($reports, $pdfRequest($filters));
if ($returns->count() !== 1
    || $returns->first()['return_number'] !== StockReturn::latest('id')->firstOrFail()->return_number
    || $returns->pluck('return_number')->contains($backReturn->return_number)) {
    throw new RuntimeException('Return report data does not match the selected filters');
}
echo "PASS: PDF reports are real files and apply date and branch filters.\n";
\App\Models\DailyIncome::create(['income_date' => today()->toDateString(), 'user_id' => $user->id, 'branch_id' => $branch->id, 'amount' => 9000]);
$user->update(['role' => 'user']);
$dailyRequest = Request::create('/pendapatan/harian-pdf');
$dailyRequest->setUserResolver(fn () => $user);
$daily = (new \App\Http\Controllers\DailyIncomeController)->dailyPdf($dailyRequest);
if ($daily->headers->get('Content-Type') !== 'application/pdf'
    || ! str_starts_with($daily->getContent(), '%PDF')
    || ! str_contains($daily->headers->get('Content-Disposition'), 'pendapatan-harian')) {
    throw new RuntimeException('Daily income report is not served as a real PDF');
}
$user->update(['role' => 'superadmin']);
echo "PASS: daily income PDF renders for regular user.\n";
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
