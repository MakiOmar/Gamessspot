<?php

namespace GamesSpot\NextLoad\Services;

use GamesSpot\NextLoad\Mail\NextLoadPinRevealMail;
use GamesSpot\NextLoad\Mail\NextLoadSecurityAlertMail;
use App\Models\CardCategory;
use GamesSpot\NextLoad\Models\NextLoadOrder;
use GamesSpot\NextLoad\Models\NextLoadOrderItem;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\SystemActivityLogger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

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
     * Send the PIN to NEXTLOAD_PIN_REVEAL_EMAIL only. Caller must already have audited.
     *
     * @throws RuntimeException when the reveal mailbox is unset or the send fails
     */
    public function mailPinToRevealInbox(NextLoadOrder $order, NextLoadOrderItem $item, string $reason, ?User $actor = null): void
    {
        $to = trim((string) config('services.nextload.pin_reveal_email', ''));
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('NEXTLOAD_PIN_REVEAL_EMAIL is not configured.');
        }

        try {
            Mail::to($to)->sendNow(new NextLoadPinRevealMail($order, $item, $reason, $actor));
        } catch (\Throwable $e) {
            Log::warning('Next Load PIN reveal mail failed', ['reference' => $order->reference, 'error' => $e->getMessage()]);
            throw new RuntimeException('Could not email the code to the configured address.', 0, $e);
        }
    }

    /**
     * PIN-free notice to the order notification inbox — the caller must already have audited.
     */
    public function mailPinRevealedAlert(NextLoadOrder $order, string $reason, ?User $actor = null): void
    {
        $this->mail(
            'Next Load code emailed to reveal inbox',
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
