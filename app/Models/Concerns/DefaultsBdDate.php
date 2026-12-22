<?php

namespace App\Models\Concerns;

/**
 * Port of the Postgres `DEFAULT bd_today()` column defaults. The MySQL
 * columns are NOT NULL without a default, so an insert that omits the date
 * (e.g. installment payment, reconciliation) failed outright.
 */
trait DefaultsBdDate
{
    public static function bootDefaultsBdDate(): void
    {
        static::creating(function ($model) {
            foreach ($model->bdDateColumns as $column) {
                if (empty($model->getAttribute($column))) {
                    $model->setAttribute($column, now('Asia/Dhaka')->toDateString());
                }
            }
        });
    }
}
