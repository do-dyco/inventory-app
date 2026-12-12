<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_balances', fn (Blueprint $t) => $t->decimal('quantity', 13, 3)->default(0)->change());
        Schema::table('stock_movements', fn (Blueprint $t) => $t->decimal('quantity', 13, 3)->change());
        Schema::table('stock_distribution_items', fn (Blueprint $t) => $t->decimal('returned_quantity', 13, 3)->default(0)->change());
        Schema::table('stock_return_items', fn (Blueprint $t) => $t->decimal('quantity', 13, 3)->change());
        Schema::table('stock_opname_items', function (Blueprint $t) {
            $t->decimal('system_quantity', 13, 3)->change();
            $t->decimal('physical_quantity', 13, 3)->nullable()->change();
            $t->decimal('difference_quantity', 13, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Rolling back stock decimals can lose inventory data.');
    }
};
