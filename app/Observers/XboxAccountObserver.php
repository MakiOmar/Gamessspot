<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\XboxAccount;
use App\Services\CacheManager;
use App\Services\SystemActivityLogger;

class XboxAccountObserver
{
    public function __construct(
        protected SystemActivityLogger $activityLogger
    ) {
    }

    public function created(XboxAccount $account): void
    {
        $this->invalidateAccountCaches();
    }

    public function updated(XboxAccount $account): void
    {
        $this->invalidateAccountCaches();
    }

    public function deleting(XboxAccount $account): void
    {
        if ($account->hasPurchaseSource()) {
            throw new \DomainException("Xbox account #{$account->id} is linked to a trader purchase order and cannot be deleted.");
        }

        $orders = Order::query()
            ->where('xbox_account_id', $account->id)
            ->get(['id', 'xbox_account_id', 'buyer_name', 'buyer_phone']);

        foreach ($orders as $order) {
            $this->activityLogger->log(
                'order.xbox_account_id_nulled',
                'order',
                (int) $order->id,
                'Order #'.$order->id,
                [
                    'previous_xbox_account_id' => $account->id,
                    'account_mail' => $account->mail,
                    'cause' => 'xbox_account_deleted',
                    'buyer_name' => $order->buyer_name,
                    'buyer_phone' => $order->buyer_phone,
                ]
            );
        }

        $this->activityLogger->log(
            'xbox_account.deleted',
            'xbox_account',
            (int) $account->id,
            $account->mail ?: ('Xbox account #'.$account->id),
            array_merge([
                'game_id' => $account->game_id,
                'orders_affected' => $orders->count(),
            ], $this->purchaseSourceMeta($account))
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function purchaseSourceMeta(XboxAccount $account): array
    {
        if (! $account->hasPurchaseSource()) {
            return [];
        }

        $account->loadMissing(['trader:id,name', 'purchaseOrder:id,po_number']);

        return [
            'trader_id' => $account->trader_id,
            'trader_name' => $account->trader?->name,
            'purchase_order_id' => $account->purchase_order_id,
            'po_number' => $account->purchaseOrder?->po_number,
            'purchase_date' => $account->purchase_date?->toDateString(),
            'original_cost' => $account->original_cost !== null ? (string) $account->original_cost : null,
        ];
    }

    public function deleted(XboxAccount $account): void
    {
        $this->invalidateAccountCaches();
    }

    public function restored(XboxAccount $account): void
    {
        $this->invalidateAccountCaches();
    }

    protected function invalidateAccountCaches(): void
    {
        try {
            CacheManager::invalidateAccounts();
            CacheManager::invalidateGames();
        } catch (\Exception $e) {
            // Cache invalidation must not break the request.
        }
    }
}
