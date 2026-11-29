<?php

namespace App\Services;

use App\Contracts\GiftCardSupplier;
use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Sells one gift card code for a category from local stock.
 * When a GiftCardSupplier is bound (e.g. Next Load package), empty local stock can fall through to the supplier.
 * Response bodies keep the `/api/orders/receive` contract (`code`, `card_details.code`, `order_id`).
 */
class CardSourcingService
{
    /**
     * @param  array<string, mixed>  $data  validated sellCard input
     * @return array{status:int, body:array<string, mixed>}
     */
    public function sell(array $data, string $lineKey, bool $isStorefront, ?int $sellerId): array
    {
        if ($isStorefront && ($duplicate = $this->duplicateResponse($data, $lineKey))) {
            return $duplicate;
        }

        $category = CardCategory::findOrFail($data['card_category_id']);
        $this->assertSalePricePositive((float) $data['price']);

        if ($category->usesLocalStock() && ($sold = $this->sellLocal($data, $lineKey, $isStorefront, $sellerId, $category))) {
            return $sold;
        }

        $supplier = $this->supplier();
        if ($supplier !== null && $category->usesSupplier()) {
            return $supplier->sell($category, $data, $lineKey, $isStorefront, $sellerId);
        }

        return $this->result(422, ['success' => false, 'message' => 'No active code found for this category.']);
    }

    /** Supplier-reported stock for a category (0 when no supplier package is installed). */
    public function supplierStock(CardCategory $category): int
    {
        return $this->supplier()?->stock($category) ?? 0;
    }

    private function supplier(): ?GiftCardSupplier
    {
        return app()->bound(GiftCardSupplier::class) ? app(GiftCardSupplier::class) : null;
    }

    /**
     * @return array{status:int, body:array<string, mixed>}|null null when no local code is left
     */
    private function sellLocal(array $data, string $lineKey, bool $isStorefront, ?int $sellerId, CardCategory $category): ?array
    {
        return DB::transaction(function () use ($data, $lineKey, $isStorefront, $sellerId, $category) {
            $card = Card::where('card_category_id', $data['card_category_id'])
                ->where('status', true)
                ->lockForUpdate()
                ->first();
            if (! $card) {
                return null;
            }

            $this->assertSalePriceFloors(
                (float) $data['price'],
                Money::normalize((string) $card->cost),
                Money::normalize((string) $category->price),
                $category,
            );

            $order = Order::create($this->orderData($data, $lineKey, $isStorefront, $sellerId, $card->id));
            $card->update(['status' => false]);

            return $this->soldResponse($card, $order);
        });
    }

    private function assertSalePricePositive(float $price): void
    {
        if ($price <= 0) {
            throw ValidationException::withMessages([
                'price' => ['Sale price must be greater than zero.'],
            ]);
        }
    }

    /**
     * Typed price must be at or above local card cost and at or above half the category list price.
     */
    private function assertSalePriceFloors(
        float $price,
        string $localCost,
        string $categoryPrice,
        ?CardCategory $category,
    ): void {
        $this->assertSalePricePositive($price);
        $typed = Money::normalize((string) $price);

        $belowCost = Money::toMillis($localCost) > 0 && Money::compare($typed, $localCost) < 0;
        $halfCategory = Money::fromMillis(intdiv(Money::toMillis($categoryPrice), 2));
        $belowHalf = Money::toMillis($categoryPrice) > 0 && Money::compare($typed, $halfCategory) < 0;

        if (! $belowCost && ! $belowHalf) {
            return;
        }

        if ($category) {
            Log::warning('Gift card sale refused: price too low', [
                'category_id' => $category->id,
                'typed_price' => $typed,
                'local_cost' => $localCost,
                'category_price' => $categoryPrice,
            ]);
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
