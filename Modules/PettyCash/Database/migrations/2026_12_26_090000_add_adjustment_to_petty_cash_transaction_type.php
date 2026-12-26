<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE petty_cash_transactions MODIFY type ENUM('deposit', 'expense', 'adjustment') NOT NULL");
    }

    public function down(): void
    {
        // Adjustment transactions increase the balance, so preserve their
        // accounting effect if this migration is rolled back.
        DB::table('petty_cash_transactions')
            ->where('type', 'adjustment')
            ->update(['type' => 'deposit']);

        DB::statement("ALTER TABLE petty_cash_transactions MODIFY type ENUM('deposit', 'expense') NOT NULL");
    }
};
