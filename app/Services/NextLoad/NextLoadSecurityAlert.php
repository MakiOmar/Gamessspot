<?php

namespace App\Services\NextLoad;

use App\Mail\NextLoadSecurityAlertMail;
use App\Models\CardCategory;
use App\Models\NextLoadOrder;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\SystemActivityLogger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Immediate operator alerts for underpriced sale attempts, pin reveals, and held supplier codes.
 * Alert bodies never include a PIN or serial.
 */
class NextLoadSecurityAlert
{
    public function __construct(private readonly SystemActivityLogger $activityLogger)
    {
    }

    /**
     * @param  array<string, mixed>  $meta  never include pins or serials
     */
    public function salePriceRefused(CardCategory $category, string $typedPrice, string $localCost, string $categoryPrice, array $meta = []): void
    {
        $this->recordAndMail(
            'next_load.sale_price_refused',
            'Gift card sale refused: price too low',
            'card_category',
            (int) $category->id,
            $category->name,
            array_merge([
                'typed_price' => $typedPrice,
                'local_cost' => $localCost,
                'category_price' => $categoryPrice,
            ], $meta),
            [
                'Category' => $category->name.' (#'.$category->id.')',
                'Typed price' => $typedPrice,
                'Local cost' => $localCost,
                'Category price' => $categoryPrice,
            ],
        );
    }

    /**
     * Mail only — the caller must already have written next_load.pin_revealed (audit before reveal).
     */
    public function mailPinRevealed(NextLoadOrder $order, string $reason, ?User $actor = null): void
    {
        $this->mail(
            'Next Load PIN revealed',
            [
                'Reference' => $order->reference,
                'Next Load id' => $order->next_load_order_id,
                'Product' => $order->product_name,
                'Actor' => $actor?->name ?? $actor?->email ?? 'unknown',
                'Reason' => $reason,
            ],
        );
    }

    public function saleHeld(NextLoadOrder $order, string $reason): void
    {
        $this->recordAndMail(
            'next_load.sale_held',
            'Next Load sale held: no sell-log row',
            'next_load_order',
            (int) $order->id,
            $order->reference,
            ['reason' => $reason],
            [
                'Reference' => $order->reference,
                'Next Load id' => $order->next_load_order_id,
                'Product' => $order->product_name,
                'Requested by' => $order->requested_by,
                'Reason' => $reason,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|int|null>  $mailDetails
     */
    private function recordAndMail(
        string $action,
        string $headline,
        ?string $subjectType,
        ?int $subjectId,
        ?string $subjectLabel,
        array $meta,
        array $mailDetails,
    ): void {
        try {
            $this->activityLogger->log($action, $subjectType, $subjectId, $subjectLabel, $meta);
        } catch (\Throwable $e) {
            Log::warning('Next Load security activity log failed', ['action' => $action, 'error' => $e->getMessage()]);
        }

        $this->mail($headline, $mailDetails);
    }

    /**
     * @param  array<string, string|int|null>  $mailDetails
     */
    private function mail(string $headline, array $mailDetails): void
    {
        $to = SettingsService::getOrderNotificationEmail();
        if (! $to || ! SettingsService::isEmailNotificationEnabled()) {
            return;
        }

        try {
            Mail::to($to)->sendNow(new NextLoadSecurityAlertMail($headline, $mailDetails));
        } catch (\Throwable $e) {
            Log::warning('Next Load security alert mail failed', ['headline' => $headline, 'error' => $e->getMessage()]);
        }
    }
}
