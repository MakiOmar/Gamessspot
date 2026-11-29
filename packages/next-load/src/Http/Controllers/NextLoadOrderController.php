<?php

namespace GamesSpot\NextLoad\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Contracts\GiftCardSupplier;
use GamesSpot\NextLoad\Models\NextLoadOrder;
use GamesSpot\NextLoad\Models\NextLoadOrderItem;
use GamesSpot\NextLoad\Services\NextLoadPurchaseService;
use GamesSpot\NextLoad\Services\NextLoadSecurityAlert;
use App\Services\SystemActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Supplier orders: list, details, status refresh, release to stock and logged pin reveal.
 */
class NextLoadOrderController extends Controller
{
    private const PER_PAGE = 25;

    private const STATUSES = array(
        NextLoadOrder::STATUS_PENDING_SEND,
        NextLoadOrder::STATUS_IN_PROGRESS,
        NextLoadOrder::STATUS_COMPLETE,
        NextLoadOrder::STATUS_FAILED,
    );

    public function __construct(
        private readonly NextLoadPurchaseService $purchases,
        private readonly GiftCardSupplier $sales,
        private readonly SystemActivityLogger $activityLogger,
        private readonly NextLoadSecurityAlert $alerts,
    ) {
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $purpose = in_array($request->query('purpose'), array(NextLoadOrder::PURPOSE_SALE, NextLoadOrder::PURPOSE_RESTOCK), true) ? $request->query('purpose') : null;
        $search = trim((string) $request->query('q', ''));

        $orders = NextLoadOrder::query()
            ->with('category:id,name')
            ->withCount('items')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($purpose, fn ($q) => $q->where('purpose', $purpose))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.$search.'%')
                ->orWhere('next_load_order_id', $search)
                ->orWhere('storefront_order_id', 'like', '%'.$search.'%')))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('manager.next-load.orders.index', array(
            'orders' => $orders,
            'statuses' => self::STATUSES,
            'filters' => array('status' => $status, 'purpose' => $purpose, 'q' => $search),
        ));
    }

    public function show(NextLoadOrder $nextLoadOrder): View
    {
        $nextLoadOrder->load(array('category:id,name', 'requester:id,name', 'items.card:id,next_load_order_item_id,status'));

        return view('manager.next-load.orders.show', array(
            'order' => $nextLoadOrder,
            'canReveal' => auth('admin')->user()?->hasRole('admin') ?? false,
        ));
    }

    public function refresh(NextLoadOrder $nextLoadOrder): JsonResponse
    {
        if (! $nextLoadOrder->isOpen()) {
            return response()->json(array('success' => true, 'message' => 'This order is already '.str_replace('_', ' ', $nextLoadOrder->status).'.'));
        }

        $order = $this->purchases->send($nextLoadOrder);
        $message = 'Status: '.str_replace('_', ' ', $order->status).($order->last_error ? ' ('.$order->last_error.')' : '');

        if ($order->isComplete() && $order->awaitsManagerSale()) {
            $sale = $this->sales->recordPendingSale($order);
            if ($sale) {
                $message .= '. Sale #'.$sale->id.' recorded in the Sell Log.';
            } else {
                $this->sales->holdUnrecordableSale($order->refresh(), 'Manager sale could not be recorded in the Sell Log.');
                $message .= '. The sale could not be recorded; the code is held for an admin.';
            }
        }

        return response()->json(array('success' => true, 'message' => $message));
    }

    public function release(NextLoadOrder $nextLoadOrder): JsonResponse
    {
        if (! $nextLoadOrder->isComplete()) {
            return response()->json(array('success' => false, 'message' => 'Only completed orders can be released to stock.'), 422);
        }
        if (! $nextLoadOrder->unconvertedItems()->exists()) {
            return response()->json(array('success' => false, 'message' => 'Every code on this order is already in stock or sold.'), 422);
        }
        if ($nextLoadOrder->awaitsManagerSale() && $this->sales->recordPendingSale($nextLoadOrder)) {
            return response()->json(array('success' => false, 'message' => 'This code belonged to a manager sale, so it was recorded in the Sell Log instead of going to stock.'), 422);
        }

        $released = $this->purchases->releaseToStock($nextLoadOrder->refresh());
        if ($nextLoadOrder->refresh()->held_at) {
            $nextLoadOrder->update(array('held_at' => null, 'hold_reason' => null));
        }
        $this->audit('next_load.released_to_stock', $nextLoadOrder, array('count' => $released));

        return response()->json(array('success' => true, 'message' => $released.' code(s) added to stock.'));
    }

    public function reveal(Request $request, NextLoadOrder $nextLoadOrder, NextLoadOrderItem $item): JsonResponse
    {
        abort_unless((int) $item->next_load_order_id === (int) $nextLoadOrder->id, 404);

        $actor = $request->user('admin');
        abort_unless($actor && $actor->hasRole('admin'), 403);

        $validated = $request->validate(array(
            'reason' => 'required|string|min:3|max:500',
        ));
        $reason = trim($validated['reason']);

        if (trim((string) config('services.nextload.pin_reveal_email', '')) === '') {
            return response()->json(array(
                'success' => false,
                'message' => 'PIN reveal email is not configured (NEXTLOAD_PIN_REVEAL_EMAIL).',
            ), 422);
        }

        // No audit record, no email.
        $this->activityLogger->log(
            'next_load.pin_revealed',
            'next_load_order',
            (int) $nextLoadOrder->id,
            $nextLoadOrder->reference,
            array('item_id' => $item->id, 'reason' => $reason),
        );

        try {
            $this->alerts->mailPinToRevealInbox($nextLoadOrder, $item, $reason, $actor);
        } catch (\RuntimeException $e) {
            return response()->json(array('success' => false, 'message' => $e->getMessage()), 422);
        }

        $this->alerts->mailPinRevealedAlert($nextLoadOrder, $reason, $actor);

        return response()->json(array(
            'success' => true,
            'message' => 'Code emailed to the configured reveal address. It is not shown here.',
        ));
    }

    private function audit(string $action, NextLoadOrder $order, array $meta = array()): void
    {
        try {
            $this->activityLogger->log($action, 'next_load_order', (int) $order->id, $order->reference, $meta);
        } catch (\Throwable) {
            // Audit logging must never block the action.
        }
    }
}
