<?php

namespace App\Services;

use App\Jobs\SendInventoryWebhookJob;
use App\Models\Game;
use App\Models\Order;
use App\Models\XboxAccount;
use Illuminate\Support\Facades\DB;

/**
 * Allocates Xbox accounts for storefront/API and manager sales.
 */
class XboxOrderSaleService
{
    public const TYPES = ['signin', 'home', 'full'];

    public function __construct(
        private AccountLoginCodeService $loginCodes
    ) {
    }

    public static function enabled(): bool
    {
        return (bool) config('services.xbox.enabled', false);
    }

    public static function isXboxPlatform(string $platform): bool
    {
        return strtolower($platform) === 'xbox';
    }

    public static function soldItemFor(string $type): string
    {
        return $type === 'full' ? 'xbox_full' : 'xbox_'.$type.'_stock';
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{body:array<string,mixed>,status:int}
     */
    public function storeApi(array $validated, bool $isStorefront, ?int $sellerId): array
    {
        if (! self::enabled()) {
            return $this->disabledResult();
        }

        $game = Game::query()->findOrFail($validated['game_id']);
        if (! $game->isXbox()) {
            return [
                'body' => ['message' => 'Game is not an Xbox title.'],
                'status' => 422,
            ];
        }

        $type = $validated['type'];
        if (! in_array($type, self::TYPES, true)) {
            return [
                'body' => ['message' => 'Invalid Xbox sale type.'],
                'status' => 422,
            ];
        }

        $isFull = $type === 'full';
        $soldItem = self::soldItemFor($type);
        $lineKey = $validated['storefront_line_key']
            ?? ($soldItem.'|game:'.$validated['game_id']);

        if ($isStorefront) {
            $existing = Order::withTrashed()
                ->where('storefront_order_id', $validated['storefront_order_id'])
                ->where('storefront_line_key', $lineKey)
                ->first();
            if ($existing) {
                if ($existing->trashed()) {
                    return [
                        'body' => [
                            'message' => 'Order was undone/deleted; refuse re-issue of secrets for the same storefront line.',
                            'order_id' => $existing->id,
                            'duplicate' => true,
                            'trashed' => true,
                        ],
                        'status' => 409,
                    ];
                }
                if (empty($existing->pos_order_id) && ! empty($validated['pos_transaction_id'])) {
                    $existing->update(['pos_order_id' => (string) $validated['pos_transaction_id']]);
                    $existing->refresh();
                }
                $account = XboxAccount::find($existing->xbox_account_id);

                return [
                    'body' => [
                        'message' => 'Order already allocated.',
                        'order_id' => $existing->id,
                        'pos_order_id' => $existing->pos_order_id,
                        'duplicate' => true,
                        'account_details' => [
                            'email' => $account?->mail,
                            'password' => $account?->password,
                        ],
                    ],
                    'status' => 200,
                ];
            }
        }

        try {
            DB::beginTransaction();

            $account = $this->lockEligibleAccount((int) $validated['game_id'], $type, $soldItem, $isFull);
            if (! $account) {
                DB::rollBack();

                return [
                    'body' => ['message' => 'No available account matches the specified criteria.'],
                    'status' => 422,
                ];
            }

            $this->decrementStock($account, $type);
            $account->refresh();

            $orderData = [
                'seller_id' => $sellerId,
                'store_profile_id' => $validated['store_profile_id'],
                'xbox_account_id' => $account->id,
                'account_id' => null,
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_name' => $validated['buyer_name'],
                'price' => $validated['price'],
                'notes' => $validated['notes'] ?? '',
                'sold_item' => $soldItem,
                'woocommerce_order_id' => $validated['wc_order_id'] ?? null,
            ];

            if ($isStorefront) {
                $orderData['storefront_order_id'] = $validated['storefront_order_id'];
                $orderData['storefront_line_key'] = $lineKey;
                $orderData['pos_order_id'] = (string) $validated['pos_transaction_id'];
            } elseif (! empty($validated['pos_transaction_id'])) {
                $orderData['pos_order_id'] = (string) $validated['pos_transaction_id'];
            }

            $order = Order::create($orderData);
            DB::commit();

            $webhookStock = $isFull
                ? XboxAccount::where('game_id', $validated['game_id'])->eligibleForFullSell()->count()
                : (int) $account->{$type.'_stock'};

            SendInventoryWebhookJob::dispatch(
                (int) $validated['game_id'],
                'xbox',
                $type,
                $webhookStock,
                'order_created'
            );

            return [
                'body' => [
                    'message' => 'Order created successfully!',
                    'order_id' => $order->id,
                    'pos_order_id' => $order->pos_order_id,
                    'account_details' => [
                        'email' => $account->mail,
                        'password' => $account->password,
                    ],
                ],
                'status' => 201,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'body' => [
                    'message' => 'Not possible to create the order. Please try again later.',
                    'error' => $e->getMessage(),
                ],
                'status' => 500,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{body:array<string,mixed>,status:int}
     */
    public function storeManager(array $validated, int $sellerId): array
    {
        if (! self::enabled()) {
            return $this->disabledResult();
        }

        $game = Game::query()->findOrFail($validated['game_id']);
        if (! $game->isXbox()) {
            return [
                'body' => ['message' => 'Game is not an Xbox title.'],
                'status' => 422,
            ];
        }

        $type = $validated['type'];
        if (! in_array($type, self::TYPES, true)) {
            return [
                'body' => ['message' => 'Invalid Xbox sale type.'],
                'status' => 422,
            ];
        }

        $isFull = $type === 'full';
        $soldItem = self::soldItemFor($type);

        try {
            DB::beginTransaction();

            $recentDuplicateExists = Order::where('seller_id', $sellerId)
                ->where('buyer_phone', $validated['buyer_phone'])
                ->where('store_profile_id', $validated['store_profile_id'])
                ->where('sold_item', $soldItem)
                ->where('price', $validated['price'])
                ->where('created_at', '>=', now()->subSeconds(5))
                ->exists();

            if ($recentDuplicateExists) {
                DB::rollBack();

                return [
                    'body' => [
                        'message' => 'A similar order was just created. Please avoid submitting the same order multiple times.',
                        'duplicate' => true,
                    ],
                    'status' => 422,
                ];
            }

            $account = $this->lockEligibleAccount((int) $validated['game_id'], $type, $soldItem, $isFull);
            if (! $account) {
                DB::rollBack();

                return [
                    'body' => ['message' => 'No available account matches the specified criteria.'],
                    'status' => 422,
                ];
            }

            $this->decrementStock($account, $type);
            $account->refresh();

            $loginCode = AccountLoginCodeService::deliversCode($type)
                ? $this->loginCodes->take($account)
                : null;

            $order = Order::create([
                'seller_id' => $sellerId,
                'store_profile_id' => $validated['store_profile_id'],
                'xbox_account_id' => $account->id,
                'account_id' => null,
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_name' => $validated['buyer_name'],
                'price' => $validated['price'],
                'notes' => '',
                'sold_item' => $soldItem,
                'login_code' => $loginCode,
                'stock_snapshot' => null,
            ]);

            DB::commit();

            $webhookStock = $isFull
                ? XboxAccount::where('game_id', $validated['game_id'])->eligibleForFullSell()->count()
                : (int) $account->{$type.'_stock'};

            SendInventoryWebhookJob::dispatch(
                (int) $validated['game_id'],
                'xbox',
                $type,
                $webhookStock,
                'order_created'
            );

            return [
                'body' => [
                    'message' => 'Order created successfully!',
                    'account_email' => $account->mail,
                    'account_password' => $account->password,
                    'login_code' => $loginCode,
                    'delivers_login_code' => AccountLoginCodeService::deliversCode($type),
                    'can_refetch_login_code' => AccountLoginCodeService::canRefetchForSoldItem($soldItem),
                    'sale_type' => $type,
                    'recent_order' => null,
                    'additional_message' => null,
                    'order_id' => $order->id,
                ],
                'status' => 200,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'body' => ['message' => 'Not possible to create the order. Please try again later.'],
                'status' => 500,
            ];
        }
    }

    /**
     * @return array{stock:int,is_available:bool}
     */
    public function checkStock(int $gameId, string $type): array
    {
        if (! self::enabled()) {
            return ['stock' => 0, 'is_available' => false];
        }

        $game = Game::query()->findOrFail($gameId);
        if (! $game->isXbox()) {
            return ['stock' => 0, 'is_available' => false];
        }

        if ($type === 'full') {
            $stock = XboxAccount::where('game_id', $gameId)->eligibleForFullSell()->count();

            return ['stock' => $stock, 'is_available' => $stock > 0];
        }

        $stockColumn = $type.'_stock';
        $statusCol = 'xbox_'.$type.'_status';

        $stock = (int) XboxAccount::where('game_id', $gameId)
            ->join('games', 'xbox_accounts.game_id', '=', 'games.id')
            ->where("games.{$statusCol}", true)
            ->sum('xbox_accounts.'.$stockColumn);

        return ['stock' => $stock, 'is_available' => $stock > 0];
    }

    public function restoreStock(Order $order): void
    {
        $account = XboxAccount::find($order->xbox_account_id);
        if (! $account) {
            return;
        }

        if ($order->sold_item === 'xbox_full') {
            $account->restoreFullSaleBundle();

            return;
        }

        if (in_array($order->sold_item, ['xbox_signin_stock', 'xbox_home_stock'], true)) {
            $account->increment($order->sold_item, 1);
        }
    }

    public function webhookStockAfterUndo(XboxAccount $account, Order $order): ?int
    {
        if ($order->sold_item === 'xbox_full') {
            return XboxAccount::where('game_id', $account->game_id)->eligibleForFullSell()->count();
        }

        if (in_array($order->sold_item, ['xbox_signin_stock', 'xbox_home_stock'], true)) {
            $account->refresh();

            return (int) $account->{$order->sold_item};
        }

        return null;
    }

    /**
     * @return array{body:array<string,mixed>,status:int}
     */
    private function disabledResult(): array
    {
        return [
            'body' => ['message' => 'Xbox is not available.'],
            'status' => 404,
        ];
    }

    private function lockEligibleAccount(int $gameId, string $type, string $soldItem, bool $isFull): ?XboxAccount
    {
        unset($soldItem);

        $query = XboxAccount::where('game_id', $gameId)
            ->join('games', 'xbox_accounts.game_id', '=', 'games.id')
            ->orderBy('xbox_accounts.created_at', 'asc');

        if ($isFull) {
            $query->eligibleForFullSell();
        } else {
            $statusCol = 'xbox_'.$type.'_status';
            $stockColumn = $type.'_stock';
            $query->where("games.{$statusCol}", true)
                ->where('xbox_accounts.'.$stockColumn, '>', 0);
        }

        return $query->select('xbox_accounts.*')->lockForUpdate()->first();
    }

    private function decrementStock(XboxAccount $account, string $type): void
    {
        if ($type === 'full') {
            $account->applyFullSale();

            return;
        }

        $account->decrement($type.'_stock', 1);
        $account->refresh();
        $account->disableFullFeatureIfNeeded();
    }
}
