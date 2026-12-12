<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->decimal('minimum_stock', 13, 3)->default(0)->change());
        Schema::table('stock_distribution_items', fn (Blueprint $t) => $t->decimal('quantity', 13, 3)->change());
    }

    public function down(): void
    {
        throw new \RuntimeException('Rolling back stock decimals can lose inventory data.');
    }
};
