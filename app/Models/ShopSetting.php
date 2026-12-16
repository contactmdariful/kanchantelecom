<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopSetting extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shop_settings";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_name",
        "business_name",
        "contact_phone_1",
        "contact_phone_2",
        "contact_email",
        "address_line1",
        "address_line2",
        "trade_license_no",
        "bin_no",
        "vat_no",
        "currency_code",
        "currency_symbol",
        "language",
        "timezone",
        "date_format",
        "number_format",
        "invoice_prefix",
        "invoice_number_format",
        "receipt_footer",
        "show_qr",
        "show_barcode",
        "receipt_width",
        "default_tax_rate",
        "tax_mode",
        "default_discount_type",
        "default_discount_value",
        "rounding_mode",
        "rounding_precision",
        "default_customer_id",
        "allow_hold_sale",
        "default_payment_method",
        "pos_preferences",
        "email_notifications",
        "email_recipients",
        "low_stock_alert_enabled",
        "purchase_alert_enabled",
        "sms_enabled",
        "sms_provider",
        "logo_url",
        "receipt_logo_url",
        "theme_color",
        "updated_by",
        "created_at",
        "updated_at",
        "default_expiry_alert_days",
        "default_supplier_return_window_days",
        "invoice_display_name",
        "website",
        "logo_path"
    ];

    protected $casts = [
        "show_qr" => "boolean",
        "show_barcode" => "boolean",
        "allow_hold_sale" => "boolean",
        "pos_preferences" => "array",
        "email_notifications" => "boolean",
        "email_recipients" => "array",
        "low_stock_alert_enabled" => "boolean",
        "purchase_alert_enabled" => "boolean",
        "sms_enabled" => "boolean",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function defaultCustomer()
    {
        return $this->belongsTo(Customer::class, "default_customer_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
