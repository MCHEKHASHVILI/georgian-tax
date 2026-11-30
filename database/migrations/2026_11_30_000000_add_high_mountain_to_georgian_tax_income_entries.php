<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Art. 82.2.გ — whether an income line came from activity in a high-mountain settlement, for its 6,000 GEL. */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('georgian-tax.database.connection');
    }

    public function up(): void
    {
        Schema::table($this->table(), function (Blueprint $table) {
            $table->boolean('high_mountain')->default(false)->after('taxable_base');
        });
    }

    public function down(): void
    {
        Schema::table($this->table(), function (Blueprint $table) {
            $table->dropColumn('high_mountain');
        });
    }

    private function table(): string
    {
        return config('georgian-tax.database.table_prefix', 'georgian_tax_') . 'income_entries';
    }
};
