<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Account;
use App\Models\XboxAccount;
use App\Models\Game;
use Illuminate\Http\Request;
use App\Exports\CustomersExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Models\Report;
use App\Models\Card;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Illuminate\Support\Str;
use App\Models\Role;
use Illuminate\Support\Facades\Http;
use App\Services\SettingsService;
use App\Services\PosSaleProductResolver;
use Rawilk\Settings\Facades\Settings;
use App\Jobs\SendInventoryWebhookJob;
use App\Jobs\NotifyPosOrderUndoneJob;
use App\Services\CacheManager;
use App\Services\CardSourcingService;
use App\Models\CardCategory;
use App\Services\AccountLoginCodeService;
use App\Services\XboxOrderSaleService;
use App\Support\PhoneUserResolver;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    protected $pagination = 10;
    protected $pos_base;

    public function __construct(private AccountLoginCodeService $loginCodes)
    {
    }

    public function login()
    {
        // Get POS settings from database
        $this->pos_base = SettingsService::getPosBaseUrl();
        $username = SettingsService::getPosUsername();
        $password = SettingsService::getPosPassword();

        // Check if a valid token is already stored in the cache
        $token = Cache::get('api_token');

        // If token is not found or expired, regenerate it
        if (!$token) {
            // API endpoint for login
            $endpoint = $this->pos_base . '/api/login';

            // Request body data
            $data = [
                'username' => $username,
                'password' => $password
            ];

            // Make a POST request to the API
            $response = Http::post($endpoint, $data);

            // Check if the request was successful
            if ($response->successful()) {
                // Parse the token from the response
                $token = $response->json()['token'];

                // Store the token in cache for 3 days
                Cache::put('api_token', $token, now()->addDays(3));

                return $token;
            }

            return false; // Return false if authentication fails
        }

        // Return the existing token from the cache
        return $token;
    }

    /**
     * Clear the cached POS API token
     *
     * @return bool
     */
    public function clearToken()
    {
        Cache::forget('api_token');
        return true;
    }
    /**
     * Display a listing of the orders.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::guard('admin')->user(); // Assuming 'admin' guard is used
        $roles = $user->roles->pluck('name');

        // Call center: sell log is search-only (no default order listing)
        if ($roles->contains('call center')) {
            $orders = Order::query()->whereRaw('1 = 0')->paginate($this->pagination);

            return $this->renderOrders($orders, $user, true);
        }

        // Get only today's orders
        $ordersQuery = Order::with([
            'seller',
            'account.game',
            'xboxAccount.game',
            'card.category',
            'reports'
        ])->whereDate('created_at', Carbon::today());

        // Check for 'admin' role
        if ($roles->contains('admin')) {
            // Apply store profile filter if 'id' is provided
            if (request()->has('id')) {
                $storeId = request()->input('id');
                $ordersQuery->where('store_profile_id', $storeId);
            }

            $orders = $ordersQuery->paginate($this->pagination);
            return $this->renderOrders($orders, $user);
        }

        // Check for 'sales' or 'account manager' roles
        if ($roles->intersect(['sales', 'account manager'])->isNotEmpty()) {
            $orders = $ordersQuery
                ->where('seller_id', $user->id)
                ->paginate($this->pagination);

            return $this->renderOrders($orders, $user);
        }

        // Check for 'accountant' role with a specific store profile ID
        if ($roles->contains('accountant') && request()->has('id')) {
            $storeId = request()->input('id');

            $orders = $ordersQuery
                ->where('store_profile_id', $storeId)
                ->orderBy('buyer_name', 'asc')
                ->paginate($this->pagination);

            return $this->renderOrders($orders, $user);
        }

        // Unauthorized case
        abort(403, 'Unauthorized action.');
    }


    /**
 * Get the latest 10 orders for a customer by buyer_phone.
 *
 * @param \Illuminate\Http\Request $request
 * @return \Illuminate\Http\JsonResponse
 */
    public function latestCustomerOrders(Request $request)
    {
        $validatedData = $request->validate([
        'buyer_phone' => 'required|string|max:15',
        ]);

        try {
            $orders = Order::with(['seller', 'account.game', 'xboxAccount.game', 'card'])
            ->where('buyer_phone', $validatedData['buyer_phone'])
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get();
            // Sold codes belong to this buyer's own history
            $orders->each(fn (Order $order) => $order->card?->makeVisible('code'));

            return response()->json([
            'success' => true,
            'orders' => $orders,
            ]);
        } catch (\Exception $e) {
            return response()->json([
            'success' => false,
            'message' => 'Failed to retrieve orders.',
            'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function uniqueBuyers()
    {
        $user = Auth::guard('admin')->user();
        $roles = $user->roles->pluck('name');

    // Check if the user is an admin
        if ($roles->contains('admin')) {
            $uniqueBuyers = Order::select('buyer_phone', 'buyer_name')
            ->groupBy('buyer_phone', 'buyer_name') // Group by buyer_phone and buyer_name to ensure uniqueness
            ->paginate(10); // Paginate the results with 10 per page

            return view('manager.unique_buyers', compact('uniqueBuyers'));
        }

    // Unauthorized case
        abort(403, 'Unauthorized action.');
    }


    /**
     * Render the orders view.
     *
     * @param \Illuminate\Pagination\LengthAwarePaginator $orders
     * @param \App\Models\User $user
     * @return \Illuminate\Contracts\View\View
     */
    protected function renderOrders($orders, $user, bool $searchOnly = false)
    {
        $status = request()->input('status', 'all');
        $storeSellers = $searchOnly ? collect() : $this->storeProfileSellers($user);

        return view('manager.orders', compact('orders', 'user', 'status', 'searchOnly', 'storeSellers'));
    }

    /**
     * Seller filter options (value => label) for the store profile opened from Store Profiles (`?id=`):
     * "Website" when it has website sales, then sellers with at least one order there.
     *
     * @return \Illuminate\Support\Collection<int|string, string>
     */
    protected function storeProfileSellers($user)
    {
        $storeId = request()->integer('id');
        if ($storeId < 1 || ! $user->can('search-customer-orders')) {
            return collect();
        }

        $sellers = User::query()
            ->whereIn('id', Order::query()->select('seller_id')->where('store_profile_id', $storeId)->whereNotNull('seller_id')->distinct())
            ->orderBy('name')
            ->pluck('name', 'id');

        if (Order::query()->where('store_profile_id', $storeId)->websiteSales()->exists()) {
            $sellers->prepend('Website', Order::WEBSITE_SELLER);
        }

        return $sellers;
    }

    /**
     * Render order table rows with column layout matching the current user's role.
     */
    protected function renderOrderRows($orders, string $status = 'all'): string
    {
        $user = Auth::user();
        $readOnly = $user && ! $user->can('manage-sell-log');

        return view('manager.partials.order_rows', [
            'orders'   => $orders,
            'status'   => $status,
            'readOnly' => $readOnly,
        ])->render();
    }

    /**
     * Search for orders by buyer phone.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function search(Request $request)
    {
        // Get the input values
        $query          = $request->input('search');
        $startDate      = $request->input('start_date');
        $endDate        = $request->input('end_date');
        $storeProfileId = $request->input('store_profile_id');
        $sellerFilter   = $request->input('seller_id') === Order::WEBSITE_SELLER ? Order::WEBSITE_SELLER : $request->integer('seller_id');
        $status         = $request->input('status', 'all'); // Default to 'all' if not provided
        $showAll        = $request->input('show_all', 0); // Check if show all is selected
        Log::info("Search Parameters - Query: $query, Start Date: $startDate, End Date: $endDate, Store Profile ID: $storeProfileId, Status: $status, Show All: $showAll");

        $user = Auth::user();
        $isCallCenter = $user->hasRole('call center');
        $isSales = $user->hasRole('sales');

        if ($isCallCenter && empty(trim((string) $query))) {
            return response()->json([
                'rows' => '<tr><td colspan="13" class="text-center text-muted">Enter a customer phone number or account email to search orders.</td></tr>',
                'pagination' => '<div id="search-pagination"></div>',
            ], 422);
        }

        // Build the query to filter orders
        $orders = Order::with(array( 'seller', 'account.game', 'xboxAccount.game', 'card.category' ));
        // Sales: own orders from the last 24 hours only (even with search-customer-orders for navbar lookup)
        if ($isSales) {
            $orders->where('seller_id', $user->id)
                ->where('created_at', '>=', Carbon::now()->subHours(24));
        } elseif (! $user->can('search-customer-orders')) {
            // Restrict to own sales unless the user can search all customer orders
            $orders->where('seller_id', $user->id);
        }

        if ($sellerFilter === Order::WEBSITE_SELLER || $sellerFilter > 0) {
            $orders->soldBy($sellerFilter);
        }

        // Filter by buyer phone if search query exists
        if ($query) {
            $orders->where(
                function ($q) use ($query) {
                    // Search by buyer phone or buyer name
                    $q->where('buyer_phone', 'like', "%$query%")
                    ->orWhere('buyer_name', 'like', "%$query%")
                    // Search by seller name
                    ->orWhereHas('seller', function ($q) use ($query) {
                        $q->where('name', 'like', "%$query%");
                    })
                    // Search by account email (related through account_id)
                    ->orWhereHas(
                        'account',
                        function ($q) use ($query) {
                            $q->where('mail', 'like', "%$query%");
                        }
                    )
                    // Card codes are encrypted: exact match only
                    ->orWhereHas('card', function ($q) use ($query) {
                        $q->where('code_hash', Card::hashCode((string) $query));
                    })
                    // Search by game title (PlayStation or Xbox account)
                    ->orWhereHas('account.game', function ($q) use ($query) {
                        $q->where('title', 'like', "%$query%");
                    })
                    ->orWhereHas('xboxAccount.game', function ($q) use ($query) {
                        $q->where('title', 'like', "%$query%");
                    });
                }
            );
        }

        // Filter by date range if both start and end dates are provided (sales are hard-capped above)
        if (! $isSales && $startDate && $endDate) {
            if ($startDate === $endDate) {
                // Filter orders created on the exact date (whole day)
                $orders->whereDate('created_at', $startDate);
            } else {
                // Filter between the date range
                $orders->whereBetween('created_at', [$startDate, $endDate]);
            }
        }

        // Filter by status if it's not 'all'
        if ($status !== 'all') {
            $orders->with(array( 'reports.seller', 'reports.latestAction.user' ));
            $orders->whereHas(
                'reports',
                function ($q) use ($status) {
                    $q->where('status', $status);
                }
            );
        }
        if ($storeProfileId != 0) {
            $orders->where('orders.store_profile_id', $storeProfileId)->orderBy('buyer_name', 'asc')->orderBy('created_at', 'desc');
        } else {
            // Default ordering when no store profile filter is applied
            $orders->orderBy('created_at', 'desc');
        }

        // Execute the query - paginate or get all results based on show_all checkbox
        if ($showAll) {
            // Get all results without pagination
            $orders = $orders->get();
            $total = $orders->count();
            $showing = "<div class=\"mb-2 mb-md-0 mobile-results-count\">Showing all {$total} results</div>";
            
            // Return the updated rows for the table without pagination
            return response()->json([
                'rows'       => $this->renderOrderRows($orders, $status),
                'pagination' => '<div id="search-pagination">' . $showing . '</div>',
            ]);
        } else {
            // Paginate the results
            $orders = $orders->paginate(20)->appends($request->all());
            $showing = "<div class=\"mb-2 mb-md-0 mobile-results-count\">Showing {$orders->firstItem()} to {$orders->lastItem()} of {$orders->total()} results</div>";
            
            // Return the updated rows for the table (assuming a partial view)
            return response()->json([
                'rows'       => $this->renderOrderRows($orders, $status),
                'pagination' => '<div id="search-pagination">' . $showing . $orders->links('vendor.pagination.bootstrap-5')->render() . '</div>',
            ]);
        }
    }

    public function searchCustomersHelper(Request $request)
    {
        // Extract search query
        $query = $request->input('search');

        // Ensure admin-only access
        $user = Auth::user();
        /*
        if (!$user->roles->contains('name', 'admin')) {
            abort(403, 'Unauthorized action.');
        }
        */
        // Query for unique customers
        $customers = Order::query()
            ->select('buyer_name', 'buyer_phone')
            ->when($query, function ($q) use ($query) {
                $q->where(function ($q) use ($query) {
                    $q->where('buyer_phone', 'like', "%$query%")
                    ->orWhere('buyer_name', 'like', "%$query%");
                });
            })
            ->distinct()
            ->orderBy('buyer_name')
            ->get();
        return $customers;
    }
    public function searchCustomers(Request $request)
    {

        $customers = $this->searchCustomersHelper($request);
        // Render a partial view with the results
        return view('manager.partials.customer_rows', compact('customers'))->render();
    }

    public function quickSearch(Request $request)
    {
        // Get the search query input
        $query = $request->input('search');
        if (empty($query)) {
            $query = $_GET['search'] ?? '';
        }

        $user = Auth::user();

        if ($user->hasRole('call center') && empty(trim((string) $query))) {
            abort(422, 'Search query is required.');
        }

        // Build the query to filter orders
        $orders = Order::with(['seller', 'account.game', 'xboxAccount.game']);

        // Navbar quick search: users with search-customer-orders can search all customer orders
        if (! $user->can('search-customer-orders')) {
            $orders->where('seller_id', $user->id);
        }
        $buyer   = false;
        $account = false;
        // Determine the type of query
        if (filter_var($query, FILTER_VALIDATE_EMAIL)) {
            // If query is a valid email, search in account email
            $orders->whereHas('account', function ($q) use ($query) {
                $q->where('mail', 'like', "%$query%");
            });
            $account = true;
        } elseif (preg_match('/^\+?\d+$/', $query)) {
            // If query is a phone number (with or without '+'), search in buyer_phone
            $orders->where('buyer_phone', 'like', "%$query%");
            $buyer   = true;
        } else {
            // Otherwise, search in buyer_name or buyer_phone
            $orders->where(function ($q) use ($query) {
                $q->where('buyer_name', 'like', "%$query%")
                  ->orWhere('buyer_phone', 'like', "%$query%");
            });
            $buyer   = true;
        }

        // Execute the query and get results
        $orders = $orders->paginate(20);
        if ($buyer && $orders && !empty($orders)) {
            $buyer = $orders[0];
        }

        // buyer_phone => user id, so result rows can link to that customer's history notes
        $historyUserIds = collect();
        $searchedUser   = null;
        if ($user->can('manage-user-history')) {
            $phones = $orders->pluck('buyer_phone')->filter()->unique()->values();
            if (preg_match('/^\+?\d+$/', (string) $query)) {
                $phones->push($query);
            }
            $historyUserIds = User::whereIn('phone', $phones->unique()->values())->pluck('id', 'phone');
            // Customer with no orders yet: still offer their history from the search page
            if (! $buyer && isset($historyUserIds[$query])) {
                $searchedUser = User::find($historyUserIds[$query], array( 'id', 'name', 'phone' ));
            }
        }

        // Return the updated rows for the table (assuming a partial view)
        return view('manager.orders-quick', compact('orders', 'buyer', 'historyUserIds', 'searchedUser'))->render();
    }


    /**
     * Export the list of customers as an Excel file.
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function customersExport()
    {
        return Excel::download(new CustomersExport(), 'customers.xlsx');
    }

    /**
     * Hand the employee a replacement login code for an order, taken from its account.
     * Capped at AccountLoginCodeService::MAX_REFETCHES per order; expected_fetches makes a
     * double submit fail instead of consuming a second code.
     */
    public function refetchLoginCode(Request $request)
    {
        $data = $request->validate([
            'order_id'         => 'required|integer',
            'expected_fetches' => 'required|integer|min:0|max:' . AccountLoginCodeService::MAX_REFETCHES,
        ]);

        $max = AccountLoginCodeService::MAX_REFETCHES;

        $response = DB::transaction(function () use ($data, $max) {
            $order = Order::lockForUpdate()->find($data['order_id']);

            if (! $order || ! $order->account_id || ! AccountLoginCodeService::canRefetchForSoldItem($order->sold_item)) {
                return response()->json(['message' => 'New login codes are only available for primary, secondary, and full orders.'], 422);
            }

            $fetches = (int) $order->login_code_fetches;

            if ($fetches >= $max) {
                return response()->json([
                    'message'       => 'The maximum of ' . $max . ' new login codes was reached for this order.',
                    'limit_reached' => true,
                    'fetches'       => $fetches,
                ], 422);
            }

            if ($fetches !== (int) $data['expected_fetches']) {
                return response()->json([
                    'message' => 'A new code was just fetched for this order. Check the order again before fetching another.',
                    'fetches' => $fetches,
                ], 409);
            }

            $account = $order->xbox_account_id
                ? XboxAccount::lockForUpdate()->find($order->xbox_account_id)
                : Account::lockForUpdate()->find($order->account_id);
            $code    = $account ? $this->loginCodes->take($account) : null;

            if ($code === null) {
                return response()->json([
                    'message' => 'No login codes left for this account.',
                    'fetches' => $fetches,
                ], 422);
            }

            $order->login_code         = $code;
            $order->login_code_fetches = $fetches + 1;
            $order->save();

            return response()->json([
                'login_code' => $code,
                'fetches'    => $fetches + 1,
                'remaining'  => $max - ($fetches + 1),
            ]);
        });

        if ($response->getStatusCode() === 200) {
            CacheManager::invalidateAccounts();
            CacheManager::invalidateOrders();
        }

        return $response;
    }

    /**
     * Undo an order by deleting it and updating the corresponding stock.
     */
    public function undo(Request $request)
    {
        DB::beginTransaction();

        try {
            $order = Order::find($request->order_id);

            if ($order) {
                // Track game details for webhook
                $gameId = null;
                $platform = null;
                $type = null;
                $newStock = null;

                if ($order->card_id) {
                    $this->updateCardStatus($order->card_id);
                } elseif ($order->xbox_account_id) {
                    $xboxAccount = XboxAccount::find($order->xbox_account_id);
                    if ($xboxAccount) {
                        $gameId = $xboxAccount->game_id;
                        $platform = 'xbox';
                        if ($order->sold_item === 'xbox_full') {
                            $type = 'full';
                        } elseif (preg_match('/^xbox_(\w+)_stock$/', (string) $order->sold_item, $matches)) {
                            $type = $matches[1];
                        }

                        app(XboxOrderSaleService::class)->restoreStock($order);

                        if ($order->login_code) {
                            $this->loginCodes->giveBack($xboxAccount->fresh(), $order->login_code);
                        }

                        $newStock = app(XboxOrderSaleService::class)->webhookStockAfterUndo($xboxAccount->fresh(), $order);
                    }
                } else {
                    // Extract game details from the order before restocking
                    $account = Account::find($order->account_id);

                    if ($account) {
                        $gameId = $account->game_id;

                        // Parse platform and type from sold_item field
                        // Examples: "ps4_primary_stock", "ps5_full"
                        if (preg_match('/^ps(\d+)_full$/', $order->sold_item, $matches)) {
                            $platform = $matches[1];
                            $type = 'full';
                        } elseif (preg_match('/ps(\d+)_(\w+)_stock/', $order->sold_item, $matches)) {
                            $platform = $matches[1];  // e.g., "4" or "5"
                            $type = $matches[2];      // e.g., "primary", "secondary", "offline"
                        }
                    }

                    // Increment the stock
                    $this->incrementAccountStock($order);

                    if ($account && $order->login_code) {
                        $this->loginCodes->giveBack($account->fresh(), $order->login_code);
                    }

                    // Get the new stock count after increment
                    if ($account) {
                        $account->refresh(); // Reload from database
                        if ($type === 'full') {
                            $newStock = Account::where('game_id', $gameId)->eligibleForFullSell()->count();
                        } else {
                            $newStock = $account->{$order->sold_item} ?? null;
                        }
                    }
                }

                if ($request->has('report_id')) {
                    $this->updateReportStatus($request->report_id);
                }

                $posNotice = NotifyPosOrderUndoneJob::forOrder($order);
                $this->deleteOrderAndReports($order);
                if ($posNotice) {
                    dispatch($posNotice);
                }

                DB::commit();

                // Flush accounts and orders cache after undo (stock restored)
                CacheManager::invalidateAccounts();
                CacheManager::invalidateOrders();
                CacheManager::invalidateGames(); // Games listings show aggregated account stock

                // ✅ NEW: Send webhook to WordPress when order is undone (stock restored)
                if ($gameId && $platform && $type) {
                    try {
                        \App\Jobs\SendInventoryWebhookJob::dispatch(
                            $gameId,
                            $platform,
                            $type,
                            $newStock,
                            'stock_updated'  // Different event type for restock
                        );
                    } catch (\Exception $e) {
                        // Don't fail the undo operation if webhook fails
                    }
                }

                return response()->json(['success' => true]);
            }

            DB::rollBack();
            // ✅ No need to manually clear cache - OrderObserver handles it automatically
            return response()->json(['success' => false]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Helper method to update card status
    private function updateCardStatus($cardId)
    {
        $card = Card::find($cardId);
        if ($card) {
            $card->status = true;
            $card->save();
        }
    }

    // Helper method to increment account stock based on sold item
    private function incrementAccountStock($order)
    {
        $account = Account::find($order->account_id);

        if (!$account) {
            return;
        }

        // Full sell restores the cross-platform bundle (keeps ps4_primary as-is)
        if (preg_match('/^ps(\d+)_full$/', $order->sold_item, $matches)) {
            $account->restoreFullSaleBundle($order->stock_snapshot);
            return;
        }

        $stockField = $this->getStockField($order->sold_item);
        if (!$stockField) {
            return;
        }

        $shouldRestoreBoth = false;
        if ($stockField === 'ps4_secondary_stock') {
            if ($account->ps5_secondary_stock == 0) {
                $shouldRestoreBoth = true;
            }
        } elseif ($stockField === 'ps5_secondary_stock') {
            if ($account->ps4_secondary_stock == 0) {
                $shouldRestoreBoth = true;
            }
        }

        $account->$stockField += 1;

        if ($shouldRestoreBoth) {
            if ($stockField === 'ps4_secondary_stock') {
                $account->ps5_secondary_stock = 1;
            } elseif ($stockField === 'ps5_secondary_stock') {
                $account->ps4_secondary_stock = 1;
            }
        }

        $account->save();
    }

    /**
     * Sync secondary stocks: When one platform's secondary stock reaches 0,
     * set the other platform's secondary stock to 0 as well
     *
     * @param Account $account
     * @param string $soldItem
     * @return void
     */
    private function syncSecondaryStocks($account, $soldItem)
    {
        $secondaryField = null;
        if ($soldItem === 'ps4_secondary_stock' || $soldItem === 'ps4_full') {
            $secondaryField = 'ps4_secondary_stock';
        } elseif ($soldItem === 'ps5_secondary_stock' || $soldItem === 'ps5_full') {
            $secondaryField = 'ps5_secondary_stock';
        }

        if (!$secondaryField) {
            return;
        }

        $account->refresh();

        if ($secondaryField === 'ps4_secondary_stock' && $account->ps4_secondary_stock == 0) {
            $account->ps5_secondary_stock = 0;
            $account->save();
        } elseif ($secondaryField === 'ps5_secondary_stock' && $account->ps5_secondary_stock == 0) {
            $account->ps4_secondary_stock = 0;
            $account->save();
        }
    }

    // Helper method to get the stock field based on sold item
    private function getStockField($soldItem)
    {
        return match ($soldItem) {
            'ps4_offline_stock' => 'ps4_offline_stock',
            'ps4_primary_stock' => 'ps4_primary_stock',
            'ps4_secondary_stock' => 'ps4_secondary_stock',
            'ps5_offline_stock' => 'ps5_offline_stock',
            'ps5_primary_stock' => 'ps5_primary_stock',
            'ps5_secondary_stock' => 'ps5_secondary_stock',
            default => null,
        };
    }

    /**
     * Decrement stocks for a sold item (single type or full bundle).
     *
     * @return array|null Offline stock snapshot taken before a full sale (stored on the order for undo), null otherwise.
     */
    private function decrementSoldItemStock(Account $account, string $soldItem, string $type, string $platform): ?array
    {
        if ($type === 'full') {
            $snapshot = $account->offlineStockSnapshot();
            // Cross-platform bundle; skip syncSecondaryStocks (bundle already clears both secondaries)
            $account->applyFullSale();

            return $snapshot;
        }

        $account->decrement($soldItem, 1);
        $this->syncSecondaryStocks($account, $soldItem);
        $account->refresh();
        $account->disableFullFeatureIfNeeded();

        return null;
    }

    // Helper method to update report status
    private function updateReportStatus($reportId)
    {
        $report = Report::find($reportId);
        if ($report && $report->status === 'needs_return') {
            $report->transitionTo('solved', 'solved', Auth::id());
        }
    }

    // Helper method to delete order and related reports
    private function deleteOrderAndReports($order)
    {
        $order->reports()->delete();
        $order->delete();
    }

    /**
     * Find an existing customer by phone or email, or create one for WooCommerce API orders.
     */
    private function resolveOrCreateApiCustomer(string $phone, string $email, string $name): User
    {
        $user = User::where('phone', $phone)->first()
            ?? User::where('email', $email)->first();

        if ($user) {
            if ($user->phone !== $phone) {
                $phoneTakenByOther = User::where('phone', $phone)
                    ->where('id', '!=', $user->id)
                    ->exists();

                if (!$phoneTakenByOther) {
                    $user->phone = $phone;
                    $user->save();
                }
            }

            return $user;
        }

        $user = User::create([
            'name'     => $name,
            'email'    => $email,
            'phone'    => $phone,
            'password' => bcrypt(Str::random(12)),
        ]);

        $defaultRole = Role::where('name', 'customer')->first();
        if ($defaultRole) {
            $user->roles()->attach($defaultRole->id);
        }

        return $user;
    }

    public function storeApi(Request $request)
    {
        if ($request->has('card_category_id')) {
            return $this->sellCard($request);
        }

        $isStorefront = $request->filled('storefront_order_id');

        $rules = [
            'store_profile_id' => 'required|exists:stores_profile,id',
            'game_id'          => 'required|exists:games,id',
            'buyer_phone'      => 'required|string|max:15',
            'buyer_name'       => 'required|string|max:100',
            'buyer_email'      => 'required|email',
            'price'            => 'required|numeric|min:0',
            'type'             => 'required|string|in:primary,secondary,full,signin,home',
            'platform'         => 'required|string|max:255',
            'storefront_line_key' => 'nullable|string|max:191',
            // Free-text attribution, e.g. "POS sales order SO2026/12 / agent name".
            'notes'            => 'nullable|string|max:500',
        ];

        if ($isStorefront) {
            $rules['storefront_order_id'] = 'required|string|max:191';
            $rules['pos_transaction_id'] = 'required|numeric';
            $rules['wc_order_id'] = 'nullable|numeric';
        } else {
            $rules['wc_order_id'] = 'required|numeric';
        }

        $validatedData = $request->validate($rules);

        if (XboxOrderSaleService::isXboxPlatform((string) $validatedData['platform'])) {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json(['message' => 'Xbox is not available.'], 404);
            }

            $user = $this->resolveOrCreateApiCustomer(
                $validatedData['buyer_phone'],
                $validatedData['buyer_email'],
                $validatedData['buyer_name']
            );
            $validatedData['buyer_name'] = $user->name;
            $result = app(XboxOrderSaleService::class)->storeApi($validatedData, $isStorefront, Auth::id());

            return response()->json($result['body'], $result['status']);
        }

        $game = Game::find($validatedData['game_id']);
        if ($game && $game->isXbox()) {
            return response()->json(['message' => 'Xbox games require platform=xbox.'], 422);
        }

        $isFull = $validatedData['type'] === 'full';
        $sold_item = $isFull
            ? "ps{$validatedData['platform']}_full"
            : "ps{$validatedData['platform']}_{$validatedData['type']}_stock";
        $lineKey = $validatedData['storefront_line_key']
            ?? ($sold_item.'|game:'.$validatedData['game_id']);

        // Idempotent replay for storefront: return existing secrets without re-allocating.
        if ($isStorefront) {
            $existing = Order::withTrashed()
                ->where('storefront_order_id', $validatedData['storefront_order_id'])
                ->where('storefront_line_key', $lineKey)
                ->first();
            if ($existing) {
                if ($existing->trashed()) {
                    return response()->json([
                        'message' => 'Order was undone/deleted; refuse re-issue of secrets for the same storefront line.',
                        'order_id' => $existing->id,
                        'duplicate' => true,
                        'trashed' => true,
                    ], 409);
                }
                if (empty($existing->pos_order_id) && ! empty($validatedData['pos_transaction_id'])) {
                    $existing->update(['pos_order_id' => (string) $validatedData['pos_transaction_id']]);
                    $existing->refresh();
                }
                $account = Account::find($existing->account_id);

                return response()->json([
                    'message' => 'Order already allocated.',
                    'order_id' => $existing->id,
                    'pos_order_id' => $existing->pos_order_id,
                    'duplicate' => true,
                    'account_details' => [
                        'email' => $account?->mail,
                        'password' => $account?->password,
                    ],
                ], 200);
            }
        }

        $user = $this->resolveOrCreateApiCustomer(
            $validatedData['buyer_phone'],
            $validatedData['buyer_email'],
            $validatedData['buyer_name']
        );

        $validatedData['buyer_name'] = $user->name;

        $platform = $validatedData['platform'];
        $sold_offline_item = "ps{$platform}_offline_stock";
        $sold_primary_item = "ps{$platform}_primary_stock";
        $sold_secondary_item = "ps{$platform}_secondary_stock";

        $accountQuery = Account::where('game_id', $validatedData['game_id'])
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->orderBy('accounts.created_at', 'asc');

        if ($isFull) {
            $accountQuery->eligibleForFullSell();
        } else {
            $sold_item_status = "ps{$platform}_{$validatedData['type']}_status";
            $accountQuery
                ->where("games.{$sold_item_status}", true)
                ->where($sold_item, '>', 0);

            if ($platform !== '5') {
                $accountQuery->where($sold_offline_item, 0);
            }
        }

        try {
            DB::beginTransaction();

            $account = $accountQuery->select('accounts.*')->lockForUpdate()->first();

            if (! $account) {
                DB::rollBack();

                return response()->json([
                    'message' => 'No available account matches the specified criteria.',
                ], 422);
            }

            $stockSnapshot = $this->decrementSoldItemStock($account, $sold_item, $validatedData['type'], $platform);
            $account->refresh();

            $order_data = [
                'stock_snapshot'       => $stockSnapshot,
                // API actor for attribution; Website label still comes from storefront_order_id.
                'seller_id'            => Auth::id(),
                'store_profile_id'     => $validatedData['store_profile_id'],
                'account_id'           => $account->id,
                'buyer_phone'          => $validatedData['buyer_phone'],
                'buyer_name'           => $validatedData['buyer_name'],
                'price'                => $validatedData['price'],
                'notes'                => $validatedData['notes'] ?? '',
                'sold_item'            => $sold_item,
                'woocommerce_order_id' => $validatedData['wc_order_id'] ?? null,
            ];

            if ($isStorefront) {
                $order_data['storefront_order_id'] = $validatedData['storefront_order_id'];
                $order_data['storefront_line_key'] = $lineKey;
                // Green POS badge in manager UI = pos_order_id set (same as manual Send to POS).
                $order_data['pos_order_id'] = (string) $validatedData['pos_transaction_id'];
            } elseif (! empty($validatedData['pos_transaction_id'])) {
                $order_data['pos_order_id'] = (string) $validatedData['pos_transaction_id'];
            }

            $order = Order::create($order_data);

            DB::commit();

            $webhookStock = $isFull
                ? Account::where('game_id', $validatedData['game_id'])->eligibleForFullSell()->count()
                : (int) $account->$sold_item;

            \App\Jobs\SendInventoryWebhookJob::dispatch(
                $validatedData['game_id'],
                $validatedData['platform'],
                $validatedData['type'],
                $webhookStock,
                'order_created'
            );

            return response()->json([
                'message'          => 'Order created successfully!',
                'order_id'         => $order->id,
                'pos_order_id'     => $order->pos_order_id,
                'account_details'  => [
                    'email'    => $account->mail,
                    'password' => $account->password,
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Not possible to create the order. Please try again later.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        // Validate incoming data
        $validatedData = $request->validate([
            'store_profile_id' => 'required|exists:stores_profile,id',
            'game_id'          => 'required|exists:games,id',
            'buyer_phone'      => 'required|string|max:15',
            'buyer_name'       => 'required|string|max:100',
            'price'            => 'required|numeric|min:0',
            'type'             => 'required|string|in:offline,primary,secondary,full,signin,home',
            'platform'         => 'required|string|max:255',
        ]);

        // Validate order amount against settings
        if (!SettingsService::validateOrderAmount($validatedData['price'])) {
            return redirect()->back()
                ->withErrors(['price' => SettingsService::getOrderAmountErrorMessage($validatedData['price'])])
                ->withInput();
        }

        // Known phone → always use the stored customer name (ignore forged/edited form value).
        $user = PhoneUserResolver::findByPhone($validatedData['buyer_phone']);
        if (! $user) {
            $user = User::create([
                'name'     => $validatedData['buyer_name'],
                'email'    => Str::random(10) . '@' . Str::random(4) . '.com',
                'phone'    => $validatedData['buyer_phone'],
                'password' => bcrypt(Str::random(12)),
            ]);

            $defaultRole = Role::where('name', 'customer')->first();
            if ($defaultRole) {
                $user->roles()->attach($defaultRole->id);
            }
        }

        $validatedData['buyer_name'] = $user->name;

        if (XboxOrderSaleService::isXboxPlatform((string) $validatedData['platform'])) {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json(['message' => 'Xbox is not available.'], 404);
            }

            $result = app(XboxOrderSaleService::class)->storeManager($validatedData, (int) Auth::id());

            return response()->json($result['body'], $result['status']);
        }

        $game = Game::find($validatedData['game_id']);
        if ($game && $game->isXbox()) {
            return response()->json(['message' => 'Xbox games require platform=xbox.'], 422);
        }

        $isFull = $validatedData['type'] === 'full';
        $platform = $validatedData['platform'];

        // Determine the sold item field dynamically
        $sold_item = $isFull
            ? "ps{$platform}_full"
            : "ps{$platform}_{$validatedData['type']}_stock";
        $sold_offline_item = "ps{$platform}_offline_stock";
        $sold_primary_item = "ps{$platform}_primary_stock";
        $sold_secondary_item = "ps{$platform}_secondary_stock";

        // Fetch the appropriate account based on type, stock availability, and game status
        $accountQuery = Account::where('game_id', $validatedData['game_id'])
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->orderBy('accounts.created_at', 'asc');

        if ($isFull) {
            $accountQuery->eligibleForFullSell();
        } else {
            $sold_item_status = "ps{$platform}_{$validatedData['type']}_status";
            $accountQuery
                ->where("games.{$sold_item_status}", true);

            if ($validatedData['type'] === 'offline') {
                $accountQuery->where($sold_item, '>', 0);
            } elseif ($validatedData['type'] === 'primary') {
                if ($platform === '5') {
                    $accountQuery->where($sold_item, '>', 0);
                } else {
                    $accountQuery->where($sold_offline_item, 0)->where($sold_item, '>', 0);
                }
            } elseif ($validatedData['type'] === 'secondary') {
                $accountQuery->where($sold_item, '>', 0);
            }
        }

        try {
            DB::beginTransaction();

            // Prevent creating duplicate orders for the same seller, buyer, game and sold item within a short time window
            $recentDuplicateExists = Order::where('seller_id', Auth::id())
                ->where('buyer_phone', $validatedData['buyer_phone'])
                ->where('store_profile_id', $validatedData['store_profile_id'])
                ->where('sold_item', $sold_item)
                ->where('price', $validatedData['price'])
                ->where('created_at', '>=', now()->subSeconds(5))
                ->exists();

            if ($recentDuplicateExists) {
                DB::rollBack();

                return response()->json([
                    'message'  => 'A similar order was just created. Please avoid submitting the same order multiple times.',
                    'duplicate'=> true,
                ], 422);
            }

            // Lock the chosen account so two sellers cannot take the same last stock concurrently
            $account = $accountQuery->select('accounts.*')->lockForUpdate()->first();

            // Check if no account was found
            if (!$account) {
                DB::rollBack();

                return response()->json([
                    'message' => 'No available account matches the specified criteria.',
                ], 422);
            }

            // Reduce the corresponding stock for the account
            $stockSnapshot = $this->decrementSoldItemStock($account, $sold_item, $validatedData['type'], $platform);
            $account->refresh();

            $loginCode = AccountLoginCodeService::deliversCode($validatedData['type'])
                ? $this->loginCodes->take($account)
                : null;

            // Check if this was an "offline" order with only 1 stock left before decrement
            $recentOrder = null;
            $message     = null;
            if (
                $validatedData['platform'] == 4 &&
                (
                    ($validatedData['type'] === 'offline' && $account->$sold_item == 0) ||
                    ($validatedData['type'] === 'primary' && $account->$sold_offline_item == 0)
                )
            ) {
                $check_for = $validatedData['type'] === 'primary' ? $sold_offline_item : $sold_item;

                $recentOrder = Order::where('account_id', $account->id)
                    ->where('sold_item', $check_for)
                    ->where('created_at', '>=', now()->subMinutes(11))
                    ->latest()
                    ->first();

                if ($recentOrder) {
                    $seller = User::find($recentOrder->seller_id);
                    if ($seller) {
                        $sold = $validatedData['type'] === 'offline' ? 'one offline' : 'the latest offline';
                        $message = $seller->name . ' has sold ' . $sold . ' from this account. Please contact him on ' . $seller->phone;
                    }
                }
            }

            // Prepare the order data
            $order_data = [
                'seller_id'        => Auth::id(),
                'store_profile_id' => $validatedData['store_profile_id'],
                'account_id'       => $account->id,
                'buyer_phone'      => $validatedData['buyer_phone'],
                'buyer_name'       => $validatedData['buyer_name'],
                'price'            => $validatedData['price'],
                'notes'            => '',
                'sold_item'        => $sold_item,
                'login_code'       => $loginCode,
                'stock_snapshot'   => $stockSnapshot,
                'updated_at'       => now(),
                'created_at'       => now(),
            ];

            // Create the order
            $order = Order::create($order_data);

            // Commit the transaction if everything succeeds
            DB::commit();
            // ✅ No need to manually clear cache - OrderObserver handles it automatically

            $webhookStock = $isFull
                ? Account::where('game_id', $validatedData['game_id'])->eligibleForFullSell()->count()
                : (int) $account->$sold_item;

            // ✅ REPLACE WITH THIS (queued job):
            \App\Jobs\SendInventoryWebhookJob::dispatch(
                $validatedData['game_id'],
                $validatedData['platform'],
                $validatedData['type'],
                $webhookStock,
                'order_created'
            );

            // Return a JSON response on success
            return response()->json([
                'message'                 => 'Order created successfully!',
                'account_email'           => $account->mail,
                'account_password'        => $account->password,
                'login_code'              => $loginCode,
                'delivers_login_code'     => AccountLoginCodeService::deliversCode($validatedData['type']),
                // Sale modal shows New Code for full sales; sell log allows primary/secondary/full.
                'can_refetch_login_code'  => AccountLoginCodeService::canRefetchForSoldItem($sold_item),
                'sale_type'               => $validatedData['type'],
                'recent_order'            => $recentOrder,
                'additional_message'      => $message,
                'order_id'                => $order->id,
            ]);
        } catch (\Exception $e) {
            // Rollback the transaction in case of any error
            DB::rollBack();

            Log::error('Dashboard order creation failed', [
                'seller_id' => Auth::id(),
                'game_id'   => $validatedData['game_id'],
                'sold_item' => $sold_item,
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'Not possible to create the order. Please try again later.',
            ], 500);
        }
    }
    public function checkStockApi(Request $request)
    {
        // Validate incoming data
        $validatedData = $request->validate([
            'game_id'  => 'required|exists:games,id',
            'platform' => 'required|string|max:255',
            'type'     => 'required|string|in:primary,secondary,full,signin,home',
        ]);

        $platform = $validatedData['platform'];

        if (XboxOrderSaleService::isXboxPlatform((string) $platform)) {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json([
                    'message' => 'Xbox is not available.',
                    'stock' => 0,
                    'is_available' => false,
                ], 404);
            }

            return response()->json(
                app(XboxOrderSaleService::class)->checkStock((int) $validatedData['game_id'], $validatedData['type'])
            );
        }

        if ($validatedData['type'] === 'full') {
            $availableStock = Account::where('game_id', $validatedData['game_id'])
                ->eligibleForFullSell()
                ->count();

            return response()->json([
                'stock'        => $availableStock,
                'is_available' => $availableStock > 0,
            ]);
        }

        // Determine the sold item field dynamically
        $sold_item        = "ps{$platform}_{$validatedData['type']}_stock";
        $sold_item_status = "ps{$platform}_{$validatedData['type']}_status";

        // Fetch available stock (full-feature accounts still count toward slot inventory)
        $availableStock = Account::where('game_id', $validatedData['game_id'])
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->where("games.{$sold_item_status}", true)
            ->sum($sold_item);

        // Return response
        return response()->json([
            'stock'         => $availableStock,
            'is_available'  => $availableStock > 0,
        ]);
    }
    public function checkCardStockApi(Request $request)
    {
        // Validate incoming data
        $validatedData = $request->validate([
            'category_id'  => 'required|exists:card_categories,id',
        ]);

        $category = CardCategory::withAvailableCount()->findOrFail($validatedData['category_id']);
        $local = $category->usesLocalStock() ? (int) $category->available_count : 0;
        $supplier = app(CardSourcingService::class)->supplierStock($category);

        return response()->json([
            'stock'              => $local + $supplier,
            'is_available'       => ($local + $supplier) > 0,
            'supplier_available' => $supplier > 0,
        ]);
    }



    public function sellCard(Request $request)
    {
        $isStorefront = $request->filled('storefront_order_id');

        $rules = [
            'card_category_id' => 'required|exists:card_categories,id',
            'store_profile_id' => 'required|exists:stores_profile,id',
            'buyer_phone'      => 'required|string|max:15',
            'buyer_name'       => 'required|string|max:100',
            'price'            => 'required|numeric|gt:0',
            'buyer_email'      => 'nullable|email',
            'storefront_line_key' => 'nullable|string|max:191',
            'notes'            => 'nullable|string|max:500',
        ];
        if ($isStorefront) {
            $rules['storefront_order_id'] = 'required|string|max:191';
            $rules['pos_transaction_id'] = 'required|numeric';
        }

        $validatedData = $request->validate($rules);
        $validatedData['buyer_name'] = PhoneUserResolver::saleBuyerName(
            $validatedData['buyer_phone'],
            $validatedData['buyer_name']
        );

        $lineKey = $validatedData['storefront_line_key']
            ?? ('card|category:'.$validatedData['card_category_id']);

        try {
            // Local stock; supplier (Next Load) only when that package is installed.
            $result = app(CardSourcingService::class)->sell($validatedData, $lineKey, $isStorefront, Auth::id());

            return response()->json($result['body'], $result['status']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Card order creation failed', [
                'seller_id' => Auth::id(),
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create order. Please try again.',
            ], 500);
        }
    }

    public function ordersWithStatus($status)
    {
        // Retrieve all orders with a related report that has status 'needs_return'
        $orders = Order::with(array( 'seller', 'account.game', 'xboxAccount.game', 'card.category', 'reports.seller', 'reports.latestAction.user' ))
        ->whereHas(
            'reports',
            function ($query) use ($status) {
                $query->where('status', $status);
            }
        )
        ->paginate($this->pagination); // Adjust pagination as needed
        // Return the view with the filtered orders
        return view('manager.orders', compact('orders', 'status'));
    }

    public function ordersWithNeedsReturn()
    {
        return $this->ordersWithStatus('needs_return');
    }

    public function ordersHasProblem()
    {
        return $this->ordersWithStatus('has_problem');
    }

    public function solvedOrders()
    {
        return $this->ordersWithStatus('solved');
    }

    /**
     * List orders with archived reports.
     *
     * @return \Illuminate\View\View
     */
    public function archivedOrders()
    {
        return $this->ordersWithStatus('archived');
    }
    public function sendToPos(Request $request)
    {
        // Check if order_ids are provided
        if (!$request->has('order_ids') || empty($request->input('order_ids'))) {
            return redirect()->route('manager.orders')->with('error', 'Please select at least one order that has not been sent to POS.');
        }

        // Validate that the order_ids are provided and are an array of valid IDs
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id' // Ensure each order ID exists in the orders table
        ], [
            'order_ids.required' => 'Please select at least one order to send to POS.',
            'order_ids.min' => 'Please select at least one order to send to POS.',
        ]);

        // Get POS settings from database
        $posProducts = PosSaleProductResolver::fromSettings();
        $store_profile_ids = SettingsService::getPosLocationMap();
        $defaultPosLocation = SettingsService::getDefaultPosLocationMap()['profile_13'] ?? 1;
        $pos_location = $defaultPosLocation; // Default POS location fallback
        // Get the array of order IDs
        $orderIds = $validated['order_ids'];
        $billing_details  = false;
        $basic_details    = false;
        $order_total      = 0;
        $order_key        = '';
        $line_items       = [];
        $buyer_phone      = false;
        $failedOrders     = [];
        // Filter orders that haven't been sent to POS (pos_order_id is null)
        $unsentOrderIds = Order::whereIn('id', $orderIds)
        ->whereNull('pos_order_id')
        ->pluck('id')
        ->toArray();

        // If all orders are already sent
        if (empty($unsentOrderIds)) {
            return redirect()->route('manager.orders')->with('info', 'All selected orders have already been sent to POS.');
        }
        // Determine POS location based on the seller's store profile
        $ordersWithSeller = Order::with('seller')
            ->whereIn('id', $unsentOrderIds)
            ->get();

        if ($ordersWithSeller->isEmpty()) {
            return redirect()->route('manager.orders')->with('error', 'No eligible orders were found to send to POS.');
        }

        $referenceSellerId = null;
        foreach ($ordersWithSeller as $orderModel) {
            if (!$orderModel->seller) {
                $pos_location = SettingsService::getDefaultPosLocationMap()['profile_17'];
                continue;
            }

            if (is_null($referenceSellerId)) {
                $referenceSellerId = $orderModel->seller_id;
                $sellerProfileId = $orderModel->seller->store_profile_id;

                if ($sellerProfileId) {
                    $profileKey = 'profile_' . $sellerProfileId;
                    $locationValue = $store_profile_ids[$profileKey] ?? null;
                    $pos_location = $locationValue !== null ? (int) $locationValue : $defaultPosLocation;
                }
            } elseif ($orderModel->seller_id !== $referenceSellerId) {
                return redirect()->route('manager.orders')->with('error', 'Selected orders must belong to the same seller to send to POS.');
            }
        }

        // Process each order ID (e.g., send each order to the POS system)
        foreach ($orderIds as $orderId) {
            try {
                // Fetch the order
                $order = Order::findOrFail($orderId);
                if ($order->sold_item === 'card') {
                    $card = Card::with('category')->find($order->card_id);
                    $card_code = $card->code;
                    $card_category = $card->category->name;
                    $account_mail = null;
                    $account_password = null;
                    $game_title = null;
                    $posProduct = $posProducts->forCard($card->category);
                } elseif ($order->xbox_account_id) {
                    $card = null;
                    $account = XboxAccount::with('game:id,title')->findOrFail($order->xbox_account_id);
                    $account_mail = $account->mail;
                    $account_password = $account->password;
                    $game_title = $account->game->title;
                    $card_code = null;
                    $card_category = null;
                    $posProduct = $posProducts->forGame($order->sold_item, (int) $account->game_id);
                } else {
                    $card = null;
                    $account = Account::with('game:id,title')->findOrFail($order->account_id);
                    $account_mail   = $account->mail;
                    $account_password   = $account->password;
                    $game_title = $account->game->title;
                    $card_code = null;
                    $card_category = null;
                    $posProduct = $posProducts->forGame($order->sold_item, (int) $account->game_id);
                }
                if ($buyer_phone && $order->buyer_phone !== $buyer_phone) {
                    return redirect()->route('manager.orders')->with('error', 'Selected orders are not for the same client.');
                }
                $buyer_phone          = $order->buyer_phone;
                $woocommerce_order_id = $order->woocommerce_order_id;
                $user = User::where('phone', $order->buyer_phone)->first();
                if ($user) {
                    // User found, get the email
                    $email = $user->email;
                } else {
                    $email = null;
                }
                if (! $billing_details) {
                    $billing_details = array(
                        "first_name" => $order->buyer_name,
                        "last_name" => "",
                        "company" => "",
                        "address_1" => "",
                        "address_2" => "",
                        "city" => "cairo",
                        "state" => "EGC",
                        "postcode" => "6108",
                        "country" => "EG",
                        "email" => $email,
                        "phone" => $order->buyer_phone
                    );
                }
                if (! $basic_details) {
                    $basic_details = array(
                        "id" => $order->id,
                        "woocommerce_order_id" => $order->woocommerce_order_id,
                        "parent_id" => 0,
                        "status" => "on-hold",
                        "currency" => "EGP",
                        "version" => "9.7.1",
                        "prices_include_tax" => false,
                        "date_created" => $order->created_at->toIso8601String(),
                        "date_modified" => $order->updated_at->toIso8601String(),
                        "discount_total" => "0.00",
                        "discount_tax" => "0.00",
                        "shipping_total" => "0.00",
                        "shipping_tax" => "0.00",
                        "cart_tax" => "0.00",
                        "total_tax" => "0.00",
                        "customer_id" => $user->id,
                        "payment_method" => "cod",
                        "payment_method_title" => "Cash on delivery",
                        "transaction_id" => "",
                        "customer_ip_address" => "41.36.182.159",
                        "customer_user_agent" => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/134.0.0.0 Safari/537.36",
                        "created_via" => "checkout",
                        "customer_note" => "",
                        "date_completed" => null,
                        "date_paid" => null,
                        "meta_data" => [],
                        "is_editable" => true,
                        "needs_payment" => true,
                        "needs_processing" => false,
                        "currency_symbol" => "EGP",
                        "shipping_lines" => array(),
                    );
                }

                // One POS line per Accounts order so each game offer and login stays on its own product.
                $line_items[] = array(
                        "name" => $order->sold_item,
                        "product_id" => $order->sold_item === 'card'
                            ? $order->card_id
                            : ($order->xbox_account_id ?: $order->account_id),
                        "variation_id" => 0,
                        "quantity" => 1,
                        "tax_class" => "",
                        "subtotal" => (string) $order->price,
                        "subtotal_tax" => "0.00",
                        "total" => (string) $order->price,
                        "total_tax" => "0.00",
                        "taxes" => array(),
                        "meta_data" => array(
                            array(
                                "id" => 1207,
                                "key" => "platform",
                                "value" => $posProduct['platform']
                            ),
                            array(
                                "id" => 1208,
                                "key" => "game_title",
                                "value" => "$game_title"
                            ),
                            array(
                                "id" => 1217,
                                "key" => "_account",
                                "value" => $account_mail
                            ),
                            array(
                                "id" => 1217,
                                "key" => "type",
                                "value" => $posProduct['type']
                            ),
                            array(
                                "id" => 1218,
                                "key" => "_password",
                                "value" => $account_password
                            ),
                            array(
                                "id" => 1219,
                                "key" => "_pos_product_id",
                                "value" => $posProduct['pos_product_id']
                            ),
                            array(
                                "id" => 1220,
                                "key" => "_card_code",
                                "value" => $card_code
                            ),
                            array(
                                "id" => 1221,
                                "key" => "_card_category",
                                "value" => $card_category
                            )
                        ),
                        "sku" => $posProduct['sku'],
                        "price" => $order->price,
                        "image" => array(
                            "id" => "",
                            "src" => ""
                        ),
                        "parent_name" => null
                );

                $order_total += $order->price;
                $order_key .= $orderId;
            } catch (\Exception $e) {
                // Store the order ID in the failedOrders array if there's an error
                $failedOrders[] = $orderId;
            }
        }
        if ($billing_details) {
            $basic_details['billing'] = $billing_details;
            $basic_details['shipping'] = $billing_details;
        }
        if ($basic_details) {
            $basic_details['line_items'] = $line_items;
            $basic_details['total'] = $order_total;
            $basic_details['order_key'] = $order_key;
            $basic_details['location_id'] = $pos_location;
        }

        // If there are failed orders, return a custom response
        if (!empty($failedOrders)) {
            return redirect()->route('manager.orders')->with('error', 'Some orders failed to be sent to POS: ' . implode(', ', $failedOrders));
        }

        $logLineItems = array_map(function ($item) {
            return array(
                'name' => $item['name'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'subtotal' => $item['subtotal'] ?? null,
                'total' => $item['total'] ?? null,
                'sku' => $item['sku'] ?? null,
            );
        }, $line_items);

        Log::info('Sending grouped orders to POS', [
            'order_ids' => $unsentOrderIds,
            'line_items' => $logLineItems,
            'total' => $order_total,
        ]);

        $token = $this->login();
        if (! $token) {
            return redirect()->route('manager.orders')->with('error', 'Failed to authenticate');
        }
        // API endpoint for creating an order
        $endpoint = $this->pos_base . '/api/accounts/orders/create/1';

        // Prepare headers for logging
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];



        // Make a POST request with Bearer token and $basic_details array as JSON
        $response = Http::withToken($token)  // Set Bearer token
                    ->post($endpoint, $basic_details);  // Send POST request with data
        // Check if the request was successful
        if ($response->successful()) {
            $body = json_decode($response->body());

            // Check if response body is valid and contains the expected structure
            if (!$body || !isset($body->created) || !isset($body->created->id)) {
                Log::warning('POS rejected Accounts sale', [
                    'order_ids' => $unsentOrderIds,
                    'response'  => mb_substr($response->body(), 0, 2000),
                ]);

                return redirect()->route('manager.orders')->with('error', $this->posSaleRejectionMessage($body->created ?? null));
            }

            $transaction_id = $body->created->id;
            // Loop through the order IDs and update each one
            foreach ($unsentOrderIds as $orderId) {
                Order::where('id', $orderId)->update([
                    'pos_order_id' => $transaction_id
                ]);
            }
            // Return a success message if all orders were sent successfully
            return redirect()->route('manager.orders')->with('success', 'Orders successfully sent to POS');
        } else {
            Log::warning('POS sale request failed', [
                'order_ids' => $unsentOrderIds,
                'status'    => $response->status(),
                'response'  => mb_substr($response->body(), 0, 2000),
            ]);
            $posReason = $response->json('error') ?: $response->json('message');
            $suffix = is_string($posReason) && $posReason !== '' ? ' — ' . Str::limit($posReason, 200) : '';

            return redirect()->route('manager.orders')->with('error', 'Failed to create order in POS system. Status: ' . $response->status() . $suffix);
        }
    }

    /**
     * POS answers 200 with `created` set to an error object (error_type + product/msg) when it cannot build the sale.
     */
    private function posSaleRejectionMessage($created): string
    {
        $errorType = is_object($created) ? ($created->error_type ?? null) : null;

        if ($errorType === 'order_product_not_found') {
            return 'POS could not find the product for "' . Str::limit((string) ($created->product ?? 'unknown item'), 150)
                . '". Sync this game or card category to POS (pos:sync-catalog) or fix the fallback POS product IDs in settings, then send again.';
        }
        if ($errorType === 'order_insuficient_product_qty') {
            return 'POS does not have enough stock for this sale: ' . Str::limit((string) ($created->msg ?? 'insufficient quantity'), 200);
        }
        if (is_string($errorType) && $errorType !== '') {
            return 'POS rejected the sale (' . Str::limit($errorType, 60) . '). Please contact support.';
        }

        return 'Invalid response from POS system. Please try again or contact support.';
    }

    public function receiveFromPos(Request $request)
    {
        try {
            $validated = $request->validate([
                'woocommerce_order_id' => 'nullable|integer',
                'storefront_order_id' => 'nullable|string|max:191',
                'order_id' => 'nullable|integer',
                'created' => 'required',
            ]);

            $posOrderId = $validated['created'];
            if (! is_numeric($posOrderId) || (int) $posOrderId <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'created must be a positive POS transaction id.',
                ], 422);
            }
            $posOrderId = (string) (int) $posOrderId;

            $woocommerceOrderId = $validated['woocommerce_order_id'] ?? null;
            $storefrontOrderId = $validated['storefront_order_id'] ?? null;
            $accountsOrderId = $validated['order_id'] ?? null;

            if (empty($woocommerceOrderId) && empty($storefrontOrderId) && empty($accountsOrderId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'order_id, storefront_order_id, or woocommerce_order_id is required.',
                ], 422);
            }

            // Storefront badge path: only stamp rows that already carry this storefront id.
            $query = Order::query()->whereNull('pos_order_id');
            if (! empty($accountsOrderId)) {
                $query->where('id', $accountsOrderId);
            } elseif (! empty($storefrontOrderId)) {
                $query->where('storefront_order_id', $storefrontOrderId);
            } else {
                $query->where('woocommerce_order_id', $woocommerceOrderId);
            }

            $orders = $query->get();

            // Fallback: storefront id missing on row but POS tx id was stored as woocommerce_order_id.
            if ($orders->isEmpty() && ! empty($storefrontOrderId) && ! empty($woocommerceOrderId) && empty($accountsOrderId)) {
                $orders = Order::query()
                    ->whereNull('pos_order_id')
                    ->where('woocommerce_order_id', $woocommerceOrderId)
                    ->get();
            }

            if ($orders->isEmpty()) {
                $alreadyQuery = Order::query()->whereNotNull('pos_order_id');
                if (! empty($accountsOrderId)) {
                    $alreadyQuery->where('id', $accountsOrderId);
                } elseif (! empty($storefrontOrderId)) {
                    $alreadyQuery->where('storefront_order_id', $storefrontOrderId);
                } else {
                    $alreadyQuery->where('woocommerce_order_id', $woocommerceOrderId);
                }

                if ($alreadyQuery->exists()) {
                    return response()->json([
                        'success' => true,
                        'already_synced' => true,
                        'message' => 'Orders already synced with POS.',
                        'data' => [
                            'woocommerce_order_id' => $woocommerceOrderId,
                            'storefront_order_id' => $storefrontOrderId,
                            'order_id' => $accountsOrderId,
                            'pos_order_id' => $posOrderId,
                            'orders_updated' => 0,
                        ],
                    ], 200);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'No matching orders found.',
                ], 404);
            }

            $ids = $orders->pluck('id')->all();
            $updatedCount = Order::query()
                ->whereIn('id', $ids)
                ->whereNull('pos_order_id')
                ->update([
                    'pos_order_id' => $posOrderId,
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => "Successfully updated {$updatedCount} order(s) with POS order ID.",
                'data' => [
                    'woocommerce_order_id' => $woocommerceOrderId,
                    'storefront_order_id' => $storefrontOrderId,
                    'order_id' => $accountsOrderId,
                    'pos_order_id' => $posOrderId,
                    'orders_updated' => $updatedCount,
                ],
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('POS receive error: '.$e->getMessage(), [
                'request_data' => $request->all(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while processing the POS data.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    public function unsendFromPos(Request $request)
    {
        // Validate that the order_ids are provided and are an array of valid IDs
        $validated = $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'exists:orders,id' // Ensure each order ID exists in the orders table
        ]);

        $orderIds = $validated['order_ids'];
        $updatedCount = 0;

        // Update each order to set pos_order_id to null
        foreach ($orderIds as $orderId) {
            $order = Order::find($orderId);
            if ($order && $order->pos_order_id) {
                $order->update(['pos_order_id' => null]);
                $updatedCount++;
            }
        }

        if ($updatedCount > 0) {
            return redirect()->route('manager.orders')->with('success', $updatedCount . ' order(s) successfully unsent from POS');
        } else {
            return redirect()->route('manager.orders')->with('info', 'No orders were unsent. Selected orders may not have been sent to POS.');
        }
    }
}
