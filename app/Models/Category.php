<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "categories";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "name",
        "created_at",
        "parent_id",
        "display_order",
        "status",
        "archived_at",
        "archived_by",
        "updated_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "archived_at" => "datetime",
        "updated_at" => "datetime",
        "display_order" => "integer",
    ];

    /** Port of the Postgres trigger prevent_category_cycle. */
    protected static function booted(): void
    {
        static::saving(function (self $category) {
            $parent = $category->parent_id;
            if (! $parent) {
                return;
            }
            for ($depth = 0; $parent !== null; $depth++) {
                if ($parent === $category->id || $depth > 100) {
                    throw new \RuntimeException('Circular category parent reference detected');
                }
                $parent = static::withoutGlobalScopes()->whereKey($parent)->value('parent_id');
            }
        });
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, "parent_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
