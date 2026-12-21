<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single global row (id=1) tracking the next business_invoice_no
 * sequence value - the Laravel-side equivalent of the original Postgres
 * sequence `public.business_invoice_seq`, which (unlike every other
 * numbering scheme in this app) is NOT scoped per shop.
 */
class BusinessInvoiceCounter extends Model
{
    protected $table = 'business_invoice_counters';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'next_seq',
    ];

    protected $casts = [
        'next_seq' => 'integer',
    ];
}
