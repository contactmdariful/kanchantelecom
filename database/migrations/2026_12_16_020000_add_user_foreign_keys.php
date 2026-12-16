<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In the original Postgres/Supabase schema, every one of these columns was
 * a foreign key to Supabase's internal `auth.users.id` (a schema this
 * Laravel app does not have — our own `users` table replaces it). The
 * per-table migrations generated in Phase 1 intentionally left these
 * columns as plain uuid columns with no constraint (see
 * docs/schema-conversion-notes.md), deferred to this single migration so
 * that it runs after `users` (created in the very first migration) and
 * after every table below (all created in Phase 1, earlier timestamps).
 *
 * NOT NULL columns -> restrict (matches Postgres' default NO ACTION
 * behavior for these FKs). Nullable columns -> set null.
 */
return new class extends Migration
{
    private array $restrict = [
        ['export_history', 'user_id'],
        ['global_roles', 'user_id'],
        ['profiles', 'user_id'],
        ['shop_impersonation_sessions', 'actor_user_id'],
        ['shop_impersonation_tokens', 'actor_user_id'],
        ['user_active_shop', 'user_id'],
        ['user_permissions', 'user_id'],
        ['user_shop_roles', 'user_id'],
    ];

    private array $setNull = [
        ['accounts_reset_snapshots', 'performed_by'],
        ['audit_logs', 'user_id'],
        ['daily_closings', 'locked_by'],
        ['damaged_items', 'created_by'],
        ['due_collections', 'created_by'],
        ['expenses', 'created_by'],
        ['installment_payments', 'created_by'],
        ['inventory_movements', 'created_by'],
        ['mobile_banking_services', 'created_by'],
        ['personal_ledger_people', 'created_by'],
        ['personal_ledger_transactions', 'created_by'],
        ['personal_ledger_transactions', 'voided_by'],
        ['print_templates', 'created_by'],
        ['purchase_drafts', 'created_by'],
        ['purchase_returns', 'deleted_by'],
        ['purchases', 'created_by'],
        ['reconciliations', 'adjusted_by'],
        ['reconciliations', 'created_by'],
        ['returns', 'created_by'],
        ['sales', 'created_by'],
        ['shop_settings', 'updated_by'],
        ['shops', 'created_by'],
        ['sms_logs', 'sent_by'],
        ['stock_movements', 'created_by'],
        ['supplier_payments', 'created_by'],
        ['ui_events', 'user_id'],
        ['warranty_claims', 'created_by'],
    ];

    public function up(): void
    {
        foreach ($this->restrict as [$table, $column]) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->foreign($column)->references('id')->on('users')->restrictOnDelete();
            });
        }

        foreach ($this->setNull as [$table, $column]) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->foreign($column)->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ([...$this->restrict, ...$this->setNull] as [$table, $column]) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->dropForeign([$column]);
            });
        }
    }
};
