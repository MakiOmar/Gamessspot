<?php

namespace GamesSpot\NextLoad\Services;

use App\Contracts\GiftCardSupplier;
use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Order;
use App\Support\Money;
use App\Services\SystemActivityLogger;
use GamesSpot\NextLoad\Models\NextLoadOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Next Load implementation of the optional gift-card wholesaler contract.
 */
class NextLoadGiftCardSupplier implements GiftCardSupplier
{
    private const SALE_CONTEXT_KEYS = ['card_category_id', 'store_profile_id', 'buyer_phone', 'buyer_name', 'price', 'notes'];

    public function __construct(
        private readonly NextLoadPurchaseService $purchases,
        private readonly NextLoadCatalog $catalog,
        private readonly SystemActivityLogger $activityLogger,
        private readonly NextLoadSecurityAlert $alerts,
    ) {
    }

    public function stock(CardCategory $category): int
    {
        return $this->catalog->supplierStock($category);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status:int, body:array<string, mixed>}
     */
    public function sell(CardCategory $category, array $data, string $lineKey, bool $isStorefront, ?int $sellerId): array
    {
        if (! $category->usesSupplier() || ! NextLoadClient::enabled()) {
            return $this->result(422, ['success' => false, 'message' => 'No active code found for this category.']);
        }

        $this->assertSupplierSalePrice((float) $data['price'], $category);

        try {
            $supplierOrder = $this->purchases->purchaseForSale(
                $category,
                $isStorefront ? (string) $data['storefront_order_id'] : null,
                $lineKey,
                $sellerId,
                $isStorefront ? null : array_intersect_key($data, array_flip(self::SALE_CONTEXT_KEYS)),
            );
        } catch (NextLoadException $e) {
            Log::warning('Next Load purchase not started', ['category_id' => $category->id, 'reason' => $e->reason]);

            return $this->result(422, ['success' => false, 'message' => $e->getMessage()]);
        }

        if ($supplierOrder->isComplete()) {
            try {
                return $this->sellSupplierItem($supplierOrder, $data, $lineKey, $isStorefront, $sellerId);
            } catch (ValidationException $e) {
                $this->holdUnrecordableSale(
                    $supplierOrder,
                    'Sale price refused after the supplier delivered the code.'
                );
                throw $e;
            }
        }

        if ($supplierOrder->isOpen()) {
            return $this->result(202, [
                'success' => false,
                'pending' => true,
                'message' => $isStorefront
                    ? 'The supplier is still processing this code. It will be retried automatically.'
                    : 'Next Load is still processing this code. The sale will be recorded in the Sell Log when Next Load delivers the code.',
                'supplier_reference' => $supplierOrder->reference,
            ]);
        }

        return $this->result(422, [
            'success' => false,
            'message' => 'The supplier could not deliver a code (not charged). Please try again.',
        ]);
    }

    public function recordPendingSale(object $supplierOrder): ?Order
    {
        if (! $supplierOrder instanceof NextLoadOrder) {
            return null;
        }

        try {
            $order = DB::transaction(function () use ($supplierOrder) {
                $locked = NextLoadOrder::whereKey($supplierOrder->id)->lockForUpdate()->first();
                if (! $locked || ! $locked->isComplete() || ! $locked->awaitsManagerSale()) {
                    return null;
                }

                $sellerId = $locked->requested_by ? (int) $locked->requested_by : null;

                return $this->sellLockedItem($locked, (array) $locked->sale_context, '', false, $sellerId)['order'] ?? null;
            });
        } catch (\Throwable $e) {
            Log::error('Next Load pending sale could not be recorded', ['reference' => $supplierOrder->reference, 'exception' => $e]);

            return null;
        }

        if ($order) {
            try {
                $this->activityLogger->log('next_load.pending_sale_recorded', 'next_load_order', (int) $supplierOrder->id, $supplierOrder->reference, ['order_id' => $order->id]);
            } catch (\Throwable) {
                // Audit logging must never undo a recorded sale.
            }
        }

        return $order;
    }

    public function holdUnrecordableSale(object $order, string $reason): void
    {
        if (! $order instanceof NextLoadOrder) {
            return;
        }

        $locked = NextLoadOrder::whereKey($order->id)->first();
        if (! $locked || $locked->held_at || $locked->consumed_at) {
            return;
        }

        $locked->update([
            'held_at' => now(),
            'hold_reason' => mb_substr($reason, 0, 500),
        ]);

        $this->alerts->saleHeld($locked->refresh(), $reason);
    }

    /**
     * @return array{status:int, body:array<string, mixed>}
     */
    private function sellSupplierItem(NextLoadOrder $supplierOrder, array $data, string $lineKey, bool $isStorefront, ?int $sellerId): array
    {
        return DB::transaction(function () use ($supplierOrder, $data, $lineKey, $isStorefront, $sellerId) {
            $locked = NextLoadOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();

            if ($isStorefront && ($duplicate = $this->duplicateResponse($data, $lineKey))) {
                return $duplicate;
            }

            $sold = $this->sellLockedItem($locked, $data, $lineKey, $isStorefront, $sellerId);
            if (! $sold) {
                return $this->result(422, ['success' => false, 'message' => 'No supplier code is left on this order.']);
            }

            return $this->soldResponse($sold['card'], $sold['order']);
        });
    }

    /**
     * @return array{card:Card, order:Order}|null
     */
    private function sellLockedItem(NextLoadOrder $locked, array $data, string $lineKey, bool $isStorefront, ?int $sellerId): ?array
    {
        $item = $locked->unconvertedItems()->orderBy('id')->first();
        if (! $item) {
            return null;
        }

        $card = $this->purchases->createCard($locked, $item, false);
        $category = $locked->category ?? CardCategory::find($locked->card_category_id);
        $this->assertSalePriceFloors(
            (float) ($data['price'] ?? 0),
            Money::normalize((string) $card->cost),
            Money::normalize((string) ($category->price ?? 0)),
            $category,
            alert: false,
        );
        $order = Order::create($this->orderData($data, $lineKey, $isStorefront, $sellerId, $card->id));
        if (! $locked->unconvertedItems()->exists()) {
            $locked->update(['consumed_at' => now()]);
        }

        return ['card' => $card, 'order' => $order];
    }

    private function assertSupplierSalePrice(float $price, CardCategory $category): void
    {
        $supplierPrice = (string) ($category->supplier_cost ?? '0');
        $product = $this->catalog->product((int) $category->next_load_product_id);
        if ($product !== null && isset($product['price'])) {
            $supplierPrice = (string) $product['price'];
        }

        $this->assertSalePriceFloors(
            $price,
            $this->catalog->localCost($supplierPrice),
            Money::normalize((string) $category->price),
            $category,
        );
    }

    private function assertSalePriceFloors(
        float $price,
        string $localCost,
        string $categoryPrice,
        ?CardCategory $category,
        bool $alert = true,
    ): void {
        if ($price <= 0) {
            throw ValidationException::withMessages([
                'price' => ['Sale price must be greater than zero.'],
            ]);
        }

        $typed = Money::normalize((string) $price);
        $belowCost = Money::toMillis($localCost) > 0 && Money::compare($typed, $localCost) < 0;
        $halfCategory = Money::fromMillis(intdiv(Money::toMillis($categoryPrice), 2));
        $belowHalf = Money::toMillis($categoryPrice) > 0 && Money::compare($typed, $halfCategory) < 0;

        if (! $belowCost && ! $belowHalf) {
            return;
        }

        if ($alert && $category) {
            $this->alerts->salePriceRefused($category, $typed, $localCost, $categoryPrice);
        }

        if ($belowCost) {
            throw ValidationException::withMessages([
                'price' => ['Sale price cannot be below the card cost ('.$localCost.').'],
            ]);
        }

        throw ValidationException::withMessages([
            'price' => ['Sale price cannot be far below the category price (minimum '.$halfCategory.').'],
        ]);
    }

    /**
     * @return array{status:int, body:array<string, mixed>}|null
     */
    private function duplicateResponse(array $data, string $lineKey): ?array
    {
        $existing = Order::withTrashed()
            ->where('storefront_order_id', $data['storefront_order_id'])
            ->where('storefront_line_key', $lineKey)
            ->first();
        if (! $existing) {
            return null;
        }

        if ($existing->trashed()) {
            return $this->result(409, [
                'success' => false,
                'message' => 'Order was undone/deleted; refuse re-issue of secrets for the same storefront line.',
                'duplicate' => true,
                'trashed' => true,
                'order_id' => $existing->id,
            ]);
        }

        if (empty($existing->pos_order_id) && ! empty($data['pos_transaction_id'])) {
            $existing->update(['pos_order_id' => (string) $data['pos_transaction_id']]);
            $existing->refresh();
        }
        $code = Card::find($existing->card_id)?->code;

        return $this->result(200, [
            'success' => true,
            'message' => 'Order already allocated.',
            'duplicate' => true,
            'code' => $code,
            'card_details' => ['code' => $code],
            'order_id' => $existing->id,
            'pos_order_id' => $existing->pos_order_id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderData(array $data, string $lineKey, bool $isStorefront, ?int $sellerId, int $cardId): array
    {
        $orderData = [
            'seller_id' => $sellerId,
            'store_profile_id' => $data['store_profile_id'],
            'account_id' => null,
            'buyer_phone' => $data['buyer_phone'],
            'buyer_name' => $data['buyer_name'],
            'price' => $data['price'],
            'notes' => $data['notes'] ?? '',
            'sold_item' => 'card',
            'card_id' => $cardId,
        ];

        if ($isStorefront) {
            $orderData['storefront_order_id'] = $data['storefront_order_id'];
            $orderData['storefront_line_key'] = $lineKey;
            $orderData['pos_order_id'] = (string) $data['pos_transaction_id'];
        } elseif (! empty($data['pos_transaction_id'])) {
            $orderData['pos_order_id'] = (string) $data['pos_transaction_id'];
        }

        return $orderData;
    }

    /**
     * @return array{status:int, body:array<string, mixed>}
     */
    private function soldResponse(Card $card, Order $order): array
    {
        return $this->result(201, [
            'success' => true,
            'message' => 'Order created successfully!',
            'code' => $card->code,
            'card_details' => ['code' => $card->code],
            'order_id' => $order->id,
            'pos_order_id' => $order->pos_order_id,
        ]);
    }

    /**
     * @return array{status:int, body:array<string, mixed>}
     */
    private function result(int $status, array $body): array
    {
        return ['status' => $status, 'body' => $body];
    }
}
