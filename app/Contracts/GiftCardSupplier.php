<?php

namespace App\Contracts;

use App\Models\CardCategory;
use App\Models\Order;

/**
 * Optional gift-card wholesaler (e.g. Next Load). Bound only when that package is installed.
 */
interface GiftCardSupplier
{
    /**
     * Buy and sell one code from the supplier for this category.
     *
     * @param  array<string, mixed>  $data  validated sellCard input
     * @return array{status:int, body:array<string, mixed>}
     */
    public function sell(CardCategory $category, array $data, string $lineKey, bool $isStorefront, ?int $sellerId): array;

    /** How many codes the supplier can still cover for this category (0 when offline or unlinked). */
    public function stock(CardCategory $category): int;

    /**
     * Turn a delivered manager-sale supplier order into a Sell Log row.
     *
     * @param  object  $supplierOrder  package-specific order model
     */
    public function recordPendingSale(object $supplierOrder): ?Order;

    /**
     * Hold a delivered code that could not become a sale (poller must not release it to stock).
     *
     * @param  object  $supplierOrder  package-specific order model
     */
    public function holdUnrecordableSale(object $supplierOrder, string $reason): void;
}
