<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Who did what" history. Additive: a new table only, filled once from the
 * records that already remember who created them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_logs')) {
            return;
        }

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id')->nullable();
            $t->uuid('user_id')->nullable();
            $t->string('category', 30);
            $t->string('summary', 500);
            $t->decimal('amount', 14, 2)->nullable();
            $t->string('entity_type', 60)->nullable();
            $t->uuid('entity_id')->nullable();
            $t->dateTime('created_at')->index();
            $t->index(['shop_id', 'created_at']);
            $t->index(['user_id', 'created_at']);
        });

        $copy = function (string $from, string $category, string $summary, string $amount, string $entity, string $where = '1 = 1') {
            DB::statement("insert into activity_logs (id, shop_id, user_id, category, summary, amount, entity_type, entity_id, created_at)
                select uuid(), x.shop_id, x.created_by, '$category', left($summary, 480), $amount, '$entity', x.id, x.created_at
                from $from where x.created_by is not null and x.created_at is not null and $where");
        };

        $copy('sales x left join customers p on p.id = x.customer_id', 'sale', "concat_ws(' · ', 'New sale', x.invoice_no, p.name)", 'x.total_amount', 'sales');
        $copy('expenses x', 'expense', "concat_ws(' · ', 'Added expense', x.category, nullif(x.note, ''))", 'x.amount', 'expenses');
        $copy('due_collections x left join accounts p on p.id = x.account_id', 'due', "concat_ws(' · ', 'Collected due', p.name)", 'x.amount', 'due_collections');
        $copy('purchases x left join suppliers p on p.id = x.supplier_id', 'purchase', "concat_ws(' · ', 'New purchase', x.invoice_no, p.name)", 'x.total_amount', 'purchases');
        $copy('purchase_returns x left join suppliers p on p.id = x.supplier_id', 'purchase', "concat_ws(' · ', 'Returned goods to supplier', x.return_number, p.name)", 'x.total_amount', 'purchase_returns');
        $copy('returns x left join sales p on p.id = x.sale_id', 'return', "concat_ws(' · ', 'Return / exchange', p.invoice_no)", 'x.total_return_value', 'returns');
        $copy('personal_ledger_transactions x left join personal_ledger_people p on p.id = x.person_id', 'ledger', "concat_ws(' · ', 'Personal ledger entry', case x.transaction_type when 'deposit' then 'Amanat deposit' when 'withdraw' then 'Amanat withdrawal' when 'expense' then 'Amanat expense' when 'hawlat_given' then 'Hawlat given' when 'hawlat_received' then 'Hawlat received' else 'Adjustment' end, p.name)", 'x.amount', 'personal_ledger_transactions');
        $copy('transactions x left join accounts p on p.id = x.account_id', 'cash',
            "concat_ws(' · ', case when x.type = 'credit' then 'Cash In' else 'Cash Out' end, p.name, nullif(x.note, ''))", 'x.amount', 'transactions',
            "x.reference_type in ('manual', 'cash_in_linked', 'cash_out_linked')");
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
