<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Xbox game account inventory (separate from PlayStation accounts).
 *
 * @property int $id
 * @property string $mail
 * @property string|null $password
 * @property string $region
 * @property bool $is_full
 * @property int $signin_stock
 * @property int $home_stock
 * @property int $game_id
 */
class XboxAccount extends Model
{
    use HasFactory;

    protected $table = 'xbox_accounts';

    protected $fillable = [
        'mail',
        'password',
        'game_id',
        'region',
        'cost',
        'birthdate',
        'login_code',
        'is_full',
        'signin_stock',
        'home_stock',
        'trader_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'purchase_date',
        'original_cost',
    ];

    public const SOURCE_FIELDS = [
        'trader_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'purchase_date',
        'original_cost',
    ];

    public const STOCK_FIELDS = [
        'signin_stock',
        'home_stock',
    ];

    protected $casts = [
        'is_full' => 'boolean',
        'purchase_date' => 'date',
        'original_cost' => 'decimal:2',
        'cost' => 'decimal:2',
    ];

    /**
     * Fresh Xbox account: 1 sign-in + 1 home. $isFull is a feature flag only.
     *
     * @param  array{signin?:bool,home?:bool}  $soldFlags
     * @return array{signin_stock:int,home_stock:int}
     */
    public static function resolveInitialStocks(bool $isFull = false, array $soldFlags = []): array
    {
        unset($isFull);

        $stocks = [
            'signin_stock' => 1,
            'home_stock' => 1,
        ];

        if (! empty($soldFlags['signin'])) {
            $stocks['signin_stock'] = 0;
        }
        if (! empty($soldFlags['home'])) {
            $stocks['home_stock'] = 0;
        }

        return $stocks;
    }

    public function isPristineForFullFeature(): bool
    {
        return self::stocksArePristine([
            'signin_stock' => (int) $this->signin_stock,
            'home_stock' => (int) $this->home_stock,
        ]);
    }

    /**
     * @param  array{signin_stock?:int,home_stock?:int}  $stocks
     */
    public static function stocksArePristine(array $stocks): bool
    {
        return (int) ($stocks['signin_stock'] ?? 0) === 1
            && (int) ($stocks['home_stock'] ?? 0) === 1;
    }

    public function canSellAsFull(): bool
    {
        if (! $this->is_full) {
            return false;
        }

        return (int) $this->signin_stock > 0 && (int) $this->home_stock > 0;
    }

    public function applyFullSale(): void
    {
        $this->signin_stock = 0;
        $this->home_stock = 0;
        $this->is_full = false;
        $this->save();
    }

    public function restoreFullSaleBundle(): void
    {
        if ((int) $this->signin_stock === 0) {
            $this->signin_stock = 1;
        }
        if ((int) $this->home_stock === 0) {
            $this->home_stock = 1;
        }
        $this->save();

        if ($this->isPristineForFullFeature()) {
            $this->is_full = true;
            $this->save();
        }
    }

    public function disableFullFeatureIfNeeded(): void
    {
        if (! $this->is_full) {
            return;
        }

        if (! $this->isPristineForFullFeature()) {
            $this->is_full = false;
            $this->save();
        }
    }

    public static function fullSellEligibleSql(string $table = 'xbox_accounts'): string
    {
        return "{$table}.is_full = 1 AND {$table}.signin_stock > 0 AND {$table}.home_stock > 0";
    }

    public function scopeEligibleForFullSell($query)
    {
        $table = $query->getModel()->getTable();

        return $query->whereRaw('('.self::fullSellEligibleSql($table).')');
    }

    public function scopeNeverSold($query)
    {
        return $query->whereDoesntHave('orders');
    }

    public function scopeWithStockLeft($query)
    {
        return $query->where(function ($q) {
            foreach (self::STOCK_FIELDS as $field) {
                $q->orWhere($field, '>', 0);
            }
        });
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'xbox_account_id');
    }

    public function game()
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    public function trader()
    {
        return $this->belongsTo(Trader::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(TraderPurchaseOrder::class, 'purchase_order_id');
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(TraderPurchaseOrderItem::class, 'purchase_order_item_id');
    }

    public function hasPurchaseSource(): bool
    {
        return $this->purchase_order_item_id !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function sourceAttributesFromItem(TraderPurchaseOrderItem $item): array
    {
        $order = $item->purchaseOrder;

        return [
            'game_id' => $item->game_id,
            'cost' => $item->cost_per_account,
            'trader_id' => $order->trader_id,
            'purchase_order_id' => $order->id,
            'purchase_order_item_id' => $item->id,
            'purchase_date' => $order->purchase_date,
            'original_cost' => $item->cost_per_account,
        ];
    }
}
