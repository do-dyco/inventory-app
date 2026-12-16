<?php
// Run: php tests/table-query-check.php (isolated SQLite).
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\DailyIncomeController;
use App\Models\DailyExpense;
use App\Models\DailyIncome;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:']);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$user = User::factory()->create(['role' => 'user']);
$other = User::factory()->create(['role' => 'user']);
foreach (range(1, 16) as $day) {
    $date = sprintf('2026-12-%02d', $day);
    DailyIncome::create(['user_id' => $user->id, 'income_date' => $date, 'amount' => 10, 'notes' => 'Probe 0', 'payment_method' => 'cash']);
    DailyExpense::create(['user_id' => $user->id, 'expense_date' => $date, 'amount' => 5, 'code' => 'TEST']);
}
DailyIncome::create(['user_id' => $other->id, 'income_date' => '2026-12-16', 'amount' => 10, 'notes' => 'Probe 0', 'payment_method' => 'private']);

$request = Request::create('/pendapatan?income_search=0&income_filter=cash&income_page=2&expense_filter=2026-12-01', 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true']);
auth()->setUser($user);
$app->instance('request', $request);
$request->setLaravelSession(app('session.store'));
$props = (new DailyIncomeController)->index($request)->toResponse($request)->getData(true)['props'];
if ($props['incomes']['total'] !== 16 || $props['incomes']['current_page'] !== 2 || count($props['incomes']['data']) !== 1
    || $props['expenses']['current_page'] !== 1 || $props['expenses']['total'] !== 1 || $props['filterOptions'] !== ['cash']) {
    throw new RuntimeException('Search, owner scope, or independent expense pagination failed.');
}

$request = Request::create('/pendapatan?income_search=missing&expense_filter=2026-02-30', 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true']);
$request->setUserResolver(fn () => $user);
$app->instance('request', $request);
$props = (new DailyIncomeController)->index($request)->toResponse($request)->getData(true)['props'];
if ($props['incomes']['total'] !== 0 || $props['expenses']['total'] !== 16 || $props['expenseTableFilters']['filter'] !== '') {
    throw new RuntimeException('Unmatched search or invalid-date handling failed.');
}

echo "PASS: owner-scoped search, filters, and independent income/expense pagination.\n";

// Server search/filter smoke for the other paginated controllers.
use App\Http\Controllers\{ActivityLogController, StockDistributionController, StockOpnameController, StockReturnController, UserController};
use App\Models\{ActivityLog, Branch, StockDistribution, StockOpname, StockReturn};

$admin = User::factory()->create(['role' => 'superadmin']);
$branchA = Branch::create(['code' => 'BRA', 'name' => 'Alpha Branch']);
$branchB = Branch::create(['code' => 'BRB', 'name' => 'Beta Branch']);
User::factory()->create(['role' => 'user', 'branch_id' => $branchA->id, 'name' => 'Alpha User']);
User::factory()->create(['role' => 'user', 'branch_id' => $branchB->id, 'name' => 'Beta User']);
$distribution = StockDistribution::create(['distribution_number' => 'DIS-PROBE-1', 'user_id' => $admin->id, 'distribution_date' => '2026-12-10', 'status' => 'POSTED', 'created_by' => $admin->id]);
StockDistribution::create(['distribution_number' => 'DIS-PROBE-2', 'user_id' => $admin->id, 'distribution_date' => '2026-12-11', 'status' => 'CANCELLED', 'created_by' => $admin->id]);
StockReturn::create(['return_number' => 'RET-PROBE-1', 'stock_distribution_id' => $distribution->id, 'user_id' => $admin->id, 'return_date' => '2026-12-12']);
StockOpname::create(['opname_number' => 'OP-PROBE-1', 'cutoff_at' => '2026-12-12 00:00:00', 'status' => 'DRAFT', 'created_by' => $admin->id]);
StockOpname::create(['opname_number' => 'OP-PROBE-2', 'cutoff_at' => '2026-12-13 00:00:00', 'status' => 'POSTED', 'created_by' => $admin->id]);
ActivityLog::create(['user_id' => $admin->id, 'action' => 'created', 'description' => 'probe entry']);

$inertia = function ($controller, array $query) use ($admin, $app) {
    $request = Request::create('/probe?'.http_build_query($query), 'GET', $query, [], [], ['HTTP_X_INERTIA' => 'true']);
    auth()->setUser($admin);
    $app->instance('request', $request);
    return $controller->index($request)->toResponse($request)->getData(true)['props'];
};
$props = $inertia(new UserController, ['search' => 'Alpha']);
if ($props['users']['total'] !== 1 || $props['users']['data'][0]['name'] !== 'Alpha User') {
    throw new RuntimeException('User search failed.');
}
$props = $inertia(new UserController, ['filter' => 'user']);
if ($props['users']['total'] !== 4) {
    throw new RuntimeException('User role filter failed.');
}
$props = $inertia(new StockDistributionController, ['search' => 'PROBE-1']);
if ($props['distributions']['total'] !== 1 || $props['distributions']['data'][0]['status'] !== 'POSTED') {
    throw new RuntimeException('Distribution search failed.');
}
$props = $inertia(new StockDistributionController, ['filter' => 'CANCELLED']);
if ($props['distributions']['total'] !== 1) {
    throw new RuntimeException('Distribution status filter failed.');
}
$props = $inertia(new StockReturnController, ['search' => 'DIS-PROBE-1']);
if ($props['returns']['total'] !== 1) {
    throw new RuntimeException('Return search by distribution number failed.');
}
$props = $inertia(new StockReturnController, ['filter' => '2026-12-12']);
if ($props['returns']['total'] !== 1) {
    throw new RuntimeException('Return date filter failed.');
}
$props = $inertia(new StockReturnController, ['filter' => 'not-a-date']);
if ($props['returns']['total'] !== 1 || $props['tableFilters']['filter'] !== '') {
    throw new RuntimeException('Invalid date filter must be ignored.');
}
$props = $inertia(new StockOpnameController, ['search' => 'PROBE-2', 'filter' => 'POSTED']);
if ($props['opnames']['total'] !== 1) {
    throw new RuntimeException('Opname search/filter failed.');
}
$props = $inertia(new ActivityLogController, ['search' => 'probe']);
if ($props['logs']['total'] !== 1 || count($props['filterOptions']) !== 1) {
    throw new RuntimeException('Activity log search or filter options failed.');
}

echo "PASS: server tables search and filter (users, distribusi, pengembalian, opname, logs).\n";
