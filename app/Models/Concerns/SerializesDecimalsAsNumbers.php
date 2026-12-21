<?php

namespace App\Models\Concerns;

/**
 * Laravel's `decimal:N` Eloquent cast returns the attribute as a fixed-
 * precision STRING, both for plain PHP access ($model->amount) and when
 * the model is serialized via toArray()/toJson() (json_encode of a PHP
 * string stays a quoted JSON string, e.g. "100.50").
 *
 * The original Postgres + PostgREST stack (what this app is being ported
 * from) serialized Postgres `numeric` columns as bare JSON numbers (e.g.
 * 100.50, unquoted). Every frontend hook/component was written against
 * that original contract, so a lot of code does plain arithmetic on these
 * fields - e.g. `total += row.amount`. When `row.amount` now arrives as a
 * *string* instead of a number, JavaScript silently does string
 * concatenation instead of addition ("0" + "100000.00" + "50.00" ->
 * "0100000.0050.00"), producing garbled totals on screen with no error
 * anywhere. This is exactly the bug found on the Personal Ledger "Person
 * Detail" page's Total Deposit/Total Withdraw cards, and - because
 * `decimal:N` is used for every money field across the app - the same
 * class of bug is latent everywhere a decimal-cast field is summed,
 * compared, or formatted as a number on the frontend.
 *
 * This trait restores the original, number-typed JSON contract at the
 * serialization boundary ONLY: every attribute cast as `decimal:N` on a
 * model using this trait comes out of toArray()/toJson() (and therefore
 * every API response built from it, including the generic /api/db/query
 * path and any RPC/bundle service that returns Eloquent models or
 * collections) as a PHP float - a bare JSON number - instead of a string.
 * Plain PHP access to $model->amount anywhere in backend code is
 * completely unaffected: it still returns the fixed-precision decimal
 * string Laravel's cast normally gives you, so no business-logic
 * computation or stored precision changes. Only what gets sent over the
 * wire to the frontend changes, back to matching what it always expected.
 */
trait SerializesDecimalsAsNumbers
{
    public function toArray()
    {
        $array = parent::toArray();

        foreach ($this->getCasts() as $attribute => $cast) {
            if (
                is_string($cast)
                && str_starts_with($cast, 'decimal:')
                && array_key_exists($attribute, $array)
                && $array[$attribute] !== null
            ) {
                $array[$attribute] = (float) $array[$attribute];
            }
        }

        return $array;
    }
}
