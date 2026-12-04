<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Art. 82.2.ა.ვ — whether an income line is salary from a budget organization for work in a high-mountain settlement, for its 3,000 GEL. */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('georgian-tax.database.connection');
    }

    public function up(): void
    {
        Schema::table($this->table(), function (Blueprint $table) {
            $table->boolean('high_mountain_budget')->default(false)->after('high_mountain');
        });
    }

    public function down(): void
    {
        Schema::table($this->table(), function (Blueprint $table) {
            $table->dropColumn('high_mountain_budget');
        });
    }

    private function table(): string
    {
        return config('georgian-tax.database.table_prefix', 'georgian_tax_') . 'income_entries';
    }
};
