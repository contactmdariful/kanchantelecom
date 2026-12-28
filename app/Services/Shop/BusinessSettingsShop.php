<?php

namespace App\Services\Shop;

use Illuminate\Support\Facades\DB;

/**
 * store_settings (name, address, phone on labels and warranty cards) is a
 * single row written for the shop that was trading first. Only that shop uses
 * and changes it; other shops print their own details.
 */
class BusinessSettingsShop
{
    public static function id(): ?string
    {
        return DB::table('sales')->orderBy('created_at')->orderBy('id')->value('shop_id')
            ?? DB::table('shops')->orderBy('created_at')->orderBy('id')->value('id');
    }
}
