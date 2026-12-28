<?php

use App\Services\Sms\SmsDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The message type columns listed only five fixed values, so amanat/hawlat
 * messages could not be logged at all. They become plain text, the untouched
 * English default messages become Bangla, and the new messages and switches are
 * added for each shop. Messages someone has rewritten are left as they are.
 */
return new class extends Migration
{
    /** The old default texts, without the trailing shop name. */
    private const OLD_DEFAULTS = [
        'sale_confirmation' => 'Dear {customer_name}, you purchased {total_amount} taka. Invoice: {invoice_no}. Paid: {paid_amount}, Due: {due_amount}. Thank you.',
        'due_reminder' => 'Dear {customer_name}, your due amount is {due_amount} taka. Please pay soon. Invoice: {invoice_no}.',
        'installment_reminder' => 'Dear {customer_name}, your installment payment of {amount} taka is due on {due_date}. Please pay on time.',
        'supplier_payment' => 'Dear {supplier_name}, transaction updated. Total purchase: {total_amount}, Paid: {paid_amount}, Due: {due_amount}.',
        'payment_received' => 'Dear {customer_name}, we received {paid_amount} taka. Remaining due: {due_amount}. Thank you.',
    ];

    public function up(): void
    {
        Schema::table('sms_logs', fn (Blueprint $t) => $t->string('message_type', 40)->nullable()->change());
        Schema::table('sms_templates', fn (Blueprint $t) => $t->string('template_type', 40)->change());
        Schema::table('sms_automation_rules', fn (Blueprint $t) => $t->string('rule_type', 40)->change());

        foreach (self::OLD_DEFAULTS as $type => $old) {
            $rows = DB::table('sms_templates')->where('template_type', $type)->get(['id', 'body']);
            foreach ($rows as $row) {
                $body = trim((string) $row->body);
                // The default text, alone or signed " - <shop name>".
                if ($body === $old || (str_starts_with($body, $old.' - ') && mb_strlen($body) - mb_strlen($old) <= 80)) {
                    DB::table('sms_templates')->where('id', $row->id)->update([
                        'title' => SmsDefaults::TEMPLATES[$type][0],
                        'body' => SmsDefaults::TEMPLATES[$type][1],
                        'language' => 'bn',
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        foreach (DB::table('sms_settings')->distinct()->pluck('shop_id') as $shopId) {
            if (! $shopId) {
                continue;
            }
            $have = DB::table('sms_templates')->where('shop_id', $shopId)->pluck('template_type')->all();
            foreach (SmsDefaults::TEMPLATES as $type => [$title, $body]) {
                if (! in_array($type, $have, true)) {
                    DB::table('sms_templates')->insert([
                        'id' => (string) Str::uuid(), 'shop_id' => $shopId, 'template_type' => $type, 'title' => $title,
                        'body' => $body, 'language' => 'bn', 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $rules = DB::table('sms_automation_rules')->where('shop_id', $shopId)->pluck('is_enabled', 'rule_type');
            foreach (SmsDefaults::RULES as $type => [$trigger, $repeat, $on]) {
                if ($rules->has($type)) {
                    continue;
                }
                // A shop that messages its sales also hears about returns and cancellations.
                if (in_array($type, ['sale_return', 'sale_cancelled'], true)) {
                    $on = (bool) $rules->get('sale_confirmation', false);
                }
                DB::table('sms_automation_rules')->insert([
                    'id' => (string) Str::uuid(), 'shop_id' => $shopId, 'rule_type' => $type, 'is_enabled' => $on,
                    'trigger_days' => $trigger, 'repeat_days' => $repeat, 'stop_when_paid' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // Supplier payment messages went out without a switch (its switch was hidden).
        DB::table('sms_automation_rules')->where('rule_type', 'supplier_payment')->update(['is_enabled' => true]);
    }

    public function down(): void
    {
        // The wider columns are kept: narrowing them would drop logged messages.
    }
};
