<?php

namespace App\Http\Controllers;

use App\Models\DailyExpense;
use App\Models\DailyIncome;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DailyIncomeController extends Controller
{
    public function index(Request $request)
    {
        $query = DailyIncome::with(['user', 'branch', 'menuItem'])->latest();

        if (!$request->user()->isSuperadmin()) {
            $query->where('user_id', $request->user()->id);
        }

        $menuItems = MenuItem::where('is_active', true)->orderBy('name')->get();

        $expenses = DailyExpense::with(['user', 'branch'])->latest();
        if (!$request->user()->isSuperadmin()) {
            $expenses->where('user_id', $request->user()->id);
        }

        $incomeSearch = $this->tableTerm($request, 'income_search');
        $incomeFilter = $this->tableTerm($request, 'income_filter');
        $expenseSearch = $this->tableTerm($request, 'expense_search');
        $expenseFilter = $this->tableDate($request, 'expense_filter');
        $filterOptions = (clone $query)->reorder()->whereNotNull('payment_method')
            ->where('payment_method', '!=', '')->distinct()->orderBy('payment_method')->pluck('payment_method');

        $query->when($incomeSearch !== '', fn ($q) => $q->where(fn ($w) => $w
            ->where('notes', 'like', "%{$incomeSearch}%")
            ->orWhere('payment_method', 'like', "%{$incomeSearch}%")
            ->orWhereHas('menuItem', fn ($m) => $m->where('name', 'like', "%{$incomeSearch}%"))
            ->orWhereHas('user', fn ($m) => $m->where('name', 'like', "%{$incomeSearch}%"))))
            ->when($incomeFilter !== '', fn ($q) => $q->where('payment_method', $incomeFilter));
        $expenses->when($expenseSearch !== '', fn ($q) => $q->where(fn ($w) => $w
            ->where('code', 'like', "%{$expenseSearch}%")
            ->orWhere('description', 'like', "%{$expenseSearch}%")
            ->orWhereHas('user', fn ($m) => $m->where('name', 'like', "%{$expenseSearch}%"))))
            ->when($expenseFilter !== '', fn ($q) => $q->whereDate('expense_date', $expenseFilter));

        return Inertia::render('pendapatan/index', [
            'incomes' => $query->orderByDesc('id')->paginate(15, ['*'], 'income_page')->withQueryString(),
            'expenses' => $expenses->orderByDesc('id')->paginate(15, ['*'], 'expense_page')->withQueryString(),
            'incomeTableFilters' => ['search' => $incomeSearch, 'filter' => $incomeFilter],
            'expenseTableFilters' => ['search' => $expenseSearch, 'filter' => $expenseFilter],
            'filterOptions' => $filterOptions,
            'menuItems' => $menuItems,
            'users' => $request->user()->isSuperadmin()
                ? User::where('role', 'user')->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id'])
                : null,
        ]);
    }

    public function dailyPdf(Request $request)
    {
        $showUser = $request->user()->isSuperadmin();
        $scope = fn ($query) => $showUser ? $query : $query->where('user_id', $request->user()->id);

        $incomes = $scope(DailyIncome::with(['menuItem', 'user']))->whereDate('income_date', today())->orderBy('id')->get();
        $expenses = $scope(DailyExpense::query())->whereDate('expense_date', today())->orderBy('id')->get();
        $dates = ['start_date' => today()->toDateString(), 'end_date' => today()->toDateString()];
        $branchName = $request->user()->branch?->name;

        return $this->pdf('pendapatan.harian-pdf', compact('dates', 'incomes', 'expenses', 'branchName', 'showUser'), 'pendapatan-harian.pdf');
    }

    public function template()
    {
        return view('pendapatan-template', [
            'menuItems' => MenuItem::where('is_active', true)->orderBy('category')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'income_date' => ['required', 'date'],
            'menu_item_id' => ['required', 'exists:menu_items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'user_id' => $request->user()->isSuperadmin()
                ? ['required', 'integer', 'exists:users,id']
                : ['nullable', 'integer', 'exists:users,id'],
        ]);
        $menu = MenuItem::findOrFail($validated['menu_item_id']);
        $validated['amount'] = $menu->price * $validated['quantity'];

        // ponytail: income belongs to the chosen branch user; superadmin may act on behalf
        $owner = $request->user()->isSuperadmin() ? User::findOrFail($validated['user_id']) : $request->user();

        DailyIncome::create(array_merge($validated, [
            'user_id' => $owner->id,
            'branch_id' => $owner->branch_id,
        ]));

        return redirect()->back()->with('success', 'Pendapatan dicatat.');
    }

    public function storeBatch(Request $request)
    {
        $validated = $request->validate([
            'income_date' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.code' => ['required', 'string', 'max:50'],
            'expenses.*.description' => ['nullable', 'string'],
            'expenses.*.amount' => ['required', 'numeric', 'min:0'],
            'user_id' => $request->user()->isSuperadmin()
                ? ['required', 'integer', 'exists:users,id']
                : ['nullable', 'integer', 'exists:users,id'],
        ]);

        // ponytail: income belongs to the chosen branch user; superadmin may act on behalf
        $owner = $request->user()->isSuperadmin() ? User::findOrFail($validated['user_id']) : $request->user();

        $menus = MenuItem::findMany(collect($validated['items'])->pluck('menu_item_id'));

        \DB::transaction(function () use ($validated, $owner, $menus) {
            foreach ($validated['items'] as $item) {
                $menu = $menus->find($item['menu_item_id']);
                DailyIncome::create([
                    'income_date' => $validated['income_date'],
                    'menu_item_id' => $menu->id,
                    'quantity' => $item['quantity'],
                    'amount' => $menu->price * $item['quantity'],
                    'payment_method' => $validated['payment_method'] ?? null,
                    'user_id' => $owner->id,
                    'branch_id' => $owner->branch_id,
                ]);
            }

            foreach ($validated['expenses'] ?? [] as $exp) {
                DailyExpense::create([
                    'expense_date' => $validated['income_date'],
                    'user_id' => $owner->id,
                    'branch_id' => $owner->branch_id,
                    'code' => $exp['code'],
                    'description' => $exp['description'] ?? null,
                    'amount' => $exp['amount'],
                    'payment_method' => $validated['payment_method'] ?? null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Pendapatan dicatat.');
    }

    public function update(Request $request, DailyIncome $dailyIncome)
    {
        $user = $request->user();

        if (!$user->isSuperadmin() && $dailyIncome->user_id !== $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'income_date' => ['required', 'date'],
            'menu_item_id' => ['required', 'exists:menu_items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);
        $menu = \App\Models\MenuItem::findOrFail($validated['menu_item_id']);
        $validated['amount'] = $menu->price * $validated['quantity'];

        $dailyIncome->update($validated);

        return redirect()->back()->with('success', 'Pendapatan diperbarui.');
    }

    public function destroy(Request $request, DailyIncome $dailyIncome)
    {
        $user = $request->user();

        if (!$user->isSuperadmin() && $dailyIncome->user_id !== $user->id) {
            abort(403);
        }

        $dailyIncome->delete();

        return redirect()->back()->with('success', 'Income deleted.');
    }
}
