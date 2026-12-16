<?php

namespace App\Services\Shop;

use App\Models\Shop;
use App\Models\ShopSetting;
use App\Services\Authz;
use Illuminate\Support\Facades\Validator;

/**
 * Faithful port of the `update-shop-settings` edge function
 * ("Phase B2 - update shop_settings (server-side validate + upsert)").
 *
 * Caller must be super_admin OR shop_admin on the target shop. Shop must
 * be active. Validates the full settings payload then upserts
 * shop_settings keyed on shop_id, exactly like the original's
 * `.upsert({...input, updated_by: userId}, {onConflict: "shop_id"})`.
 */
class ShopSettingsUpdateService
{
    /** @return array{0:int,1:array} [status, body] */
    public function attempt(?string $callerId, array $input): array
    {
        if (! $callerId) {
            return [401, ['error' => 'unauthorized']];
        }

        $shopId = (string) ($input['shop_id'] ?? '');
        if ($shopId === '') {
            return [400, ['error' => 'validation_failed', 'details' => ['shop_id' => ['required']]]];
        }

        $validator = Validator::make($input, [
            'shop_id' => ['required', 'uuid'],
            'currency_code' => ['required', 'string', 'size:3'],
            'currency_symbol' => ['required', 'string', 'min:1', 'max:4'],
            'language' => ['required', 'in:en,bn'],
            'timezone' => ['required', 'string', 'max:64'],
            'date_format' => ['required', 'in:DD/MM/YYYY,MM/DD/YYYY,YYYY-MM-DD,DD-MMM-YYYY'],
            'number_format' => ['required', 'in:en-BD,en-US,en-IN,en-GB'],
            'invoice_prefix' => ['required', 'string', 'max:20'],
            'invoice_number_format' => ['required', 'string', 'max:120'],
            'receipt_width' => ['required', 'in:58mm,80mm,A4'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_mode' => ['required', 'in:inclusive,exclusive,none'],
            'default_discount_type' => ['required', 'in:flat,percent'],
            'default_discount_value' => ['required', 'numeric', 'min:0'],
            'rounding_mode' => ['required', 'in:none,nearest,up,down'],
            'rounding_precision' => ['required', 'integer', 'min:0', 'max:4'],
            'allow_hold_sale' => ['required', 'boolean'],
            'default_payment_method' => ['required', 'string', 'max:40'],
            'email_notifications' => ['required', 'boolean'],
            'email_recipients' => ['array', 'max:20'],
            'email_recipients.*' => ['email'],
            'low_stock_alert_enabled' => ['required', 'boolean'],
            'purchase_alert_enabled' => ['required', 'boolean'],
            'sms_enabled' => ['required', 'boolean'],
            'theme_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'logo_url' => ['nullable', 'url', 'max:500'],
            'receipt_logo_url' => ['nullable', 'url', 'max:500'],
        ]);
        if ($validator->fails()) {
            return [400, ['error' => 'validation_failed', 'details' => $validator->errors()]];
        }

        $isSuper = Authz::isSuperAdmin($callerId);
        $allowed = $isSuper || Authz::hasShopRole($callerId, $shopId, ['shop_admin']);
        if (! $allowed) {
            return [403, ['error' => 'forbidden']];
        }

        $shop = Shop::find($shopId);
        if (! $shop) {
            return [404, ['error' => 'shop_not_found']];
        }
        if ($shop->status !== 'active') {
            return [409, ['error' => 'shop_not_active']];
        }

        $fillable = (new ShopSetting)->getFillable();
        $data = array_intersect_key($input, array_flip($fillable));
        $data['updated_by'] = $callerId;
        unset($data['shop_id']);

        if (isset($data['email_recipients']) && is_array($data['email_recipients'])) {
            $data['email_recipients'] = json_encode(array_values($data['email_recipients']));
        }
        if (isset($data['pos_preferences']) && is_array($data['pos_preferences'])) {
            $data['pos_preferences'] = json_encode($data['pos_preferences']);
        }

        // shop_id is the upsert key, not mass-assignable - set it directly
        // on the model rather than relying on $fillable to carry it through
        // firstOrNew()'s constructor-fill on the create path.
        $settings = ShopSetting::firstOrNew(['shop_id' => $shopId]);
        $settings->shop_id = $shopId;
        $settings->fill($data);
        $settings->save();

        return [200, ['ok' => true]];
    }
}
