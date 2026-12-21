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

        // `email_recipients` and `pos_preferences` are both cast `array`
        // on the ShopSetting model (see $casts) - Eloquent's ArrayCast
        // ALREADY json_encode()s whatever value it's given on save. Manually
        // json_encode()-ing them here first, before $settings->fill($data),
        // meant the model cast then encoded that *string* a second time
        // ('["a@b.com"]' became '"[\"a@b.com\"]"' in the DB), so every read
        // back out decoded to a literal JSON-ish *string*, not an array -
        // silently corrupting both columns on every single Settings save
        // (discovered via a live round-trip test during the 2026-12-22
        // audit: pos_preferences came back as {"scalar":"[]"} and
        // email_recipients as the literal string "[]" after a save with
        // unrelated field changes). Just keep the plain PHP array here and
        // let the model's own cast do the one and only encoding.
        if (isset($data['email_recipients']) && is_array($data['email_recipients'])) {
            $data['email_recipients'] = array_values($data['email_recipients']);
        }
        if (array_key_exists('pos_preferences', $data)) {
            // `pos_preferences` is a key-value map, not a list - PHP has no
            // native way to tell an empty JSON object `{}` apart from an
            // empty array `[]` (json_decode('{}', true) === json_decode('[]',
            // true) === []), so by the time the request body reaches here an
            // empty map and an empty list are indistinguishable. Casting to
            // an object before handing it to Eloquent's `array` cast forces
            // its json_encode() to always emit `{}` for an empty map (object
            // syntax), matching what get_shop_settings/ShopSettingsService
            // and the frontend's zod schema (z.record(...)) both require.
            $data['pos_preferences'] = (object) ($data['pos_preferences'] ?? []);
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
