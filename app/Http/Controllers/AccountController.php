<?php

namespace App\Http\Controllers;

use App\Models\Account; // Assuming Account is the model
use App\Http\Requests\VoidTraderTransactionRequest;
use Illuminate\Http\Request;
use App\Models\Game;
use App\Exports\AccountsExport;
use App\Models\Trader;
use App\Services\PurchaseOrderAccountService;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Cache;
use App\Services\CacheManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $method = $request->route()?->getActionMethod();

            if (in_array($method, array('index', 'search'), true)) {
                Gate::authorize('view-game-accounts');
            } elseif (in_array($method, array('importPage', 'import', 'template'), true)) {
                Gate::authorize('import-accounts');
            } else {
                Gate::authorize('manage-accounts');
            }

            return $next($request);
        });
    }

    /**
     * Dedicated upload UI for staff who can import but must not browse account credentials.
     */
    public function importPage()
    {
        $traders = Trader::active()->orderBy('name')->get(array('id', 'name'));

        return view('manager.accounts-import', compact('traders'));
    }

    // Display the accounts table
    public function index()
    {
        // Get current page from request
        $page = request()->input('page', 1);
        
        // Get cache key for this listing
        $cacheKey = CacheManager::getAccountListingKey($page);
        
        // ✅ Cache account listings with pagination
        $accounts = CacheManager::getAccountListing($page, function () {
            return Account::with(array('game', 'trader:id,name', 'purchaseOrder:id,po_number'))
                ->orderBy('created_at', 'asc')
                ->paginate(10);
        });

        $games = Game::playStation()->orderBy('title')->get();
        $traders = Trader::active()->orderBy('name')->get(array('id', 'name'));

        // Get the flag emojis from the config
        $flags = config('flags.flags'); // This retrieves the array of flags
        
        // Get cache metadata
        $cacheMetadata = CacheManager::getCacheMetadata($cacheKey);
        $fromCache = CacheManager::wasCacheHit($cacheKey);

        // Return the view with the accounts data
        return view('manager.accounts', compact('accounts', 'games', 'traders', 'flags', 'cacheKey', 'cacheMetadata', 'fromCache'));
    }
    public function export()
    {
        return Excel::download(new AccountsExport(), 'accounts.xlsx');
    }

    public function import(Request $request, PurchaseOrderAccountService $intake)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240', // 10MB max
            'purchase_order_item_id' => 'required|integer|exists:trader_purchase_order_items,id',
        ], [
            'purchase_order_item_id.required' => 'Select a trader, purchase order and game before importing.',
        ]);

        try {
            $result = $intake->importForLine((int) $request->input('purchase_order_item_id'), $request->file('file'));

            // ✅ No need to manually clear cache - AccountObserver handles it
            // Observer will automatically invalidate cache when accounts are created

            $message = "Imported {$result['imported']} account(s). Line progress: Imported {$result['line_imported']} / {$result['line_quantity']}.";
            if ($result['skipped'] > 0) {
                $message .= " {$result['skipped']} row(s) were skipped due to errors.";
            }

            return response()->json(array_merge(array('success' => $message), $result));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Account import failed', array(
                'purchase_order_item_id' => $request->input('purchase_order_item_id'),
                'user_id' => $request->user('admin')?->id,
                'exception' => $e,
            ));

            return response()->json([
                'error' => 'Import failed. Please check the file format and try again; the error was logged for support.',
            ], 422);
        }
    }

    public function template()
    {
        $templateData = [
            [
                'Mail', 'Password', 'Region', 'Birthdate', 'Login Code', 'Is Full',
                'PS4 Primary Stock', 'PS4 Secondary Stock', 'PS4 Offline Stock',
                'PS5 Primary Stock', 'PS5 Secondary Stock', 'PS5 Offline Stock'
            ],
            [
                'example@email.com', 'password123', 'US', '1990-01-01', 'ABC123', '0',
                '1', '1', '2', '1', '1', '1'
            ]
        ];

        return Excel::download(new class($templateData) implements \Maatwebsite\Excel\Concerns\FromArray {
            private $data;
            
            public function __construct($data) {
                $this->data = $data;
            }
            
            public function array(): array {
                return $this->data;
            }
        }, 'accounts_template.xlsx');
    }

    public function search(Request $request)
    {
        $query = $request->input('search');

        $accounts = Account::with(array('game', 'trader:id,name', 'purchaseOrder:id,po_number'))
        ->where('mail', 'like', "%{$query}%")
        ->orWhereHas(
            'game',
            function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%");
            }
        )
        ->orderBy('created_at', 'asc');
        $accounts = $accounts->paginate(20)->appends($request->all());
        $showing = "<div class=\"mb-2 mb-md-0 mobile-results-count\">Showing {$accounts->firstItem()} to {$accounts->lastItem()} of {$accounts->total()} results</div>";
        // Return the updated rows for the table (assuming a partial view)
        return response()->json([
            'rows' => view('manager.partials.account_rows', compact('accounts'))->render(),
            'pagination' => '<div id="search-pagination">' . $showing . $accounts->links('vendor.pagination.bootstrap-5')->render() . '</div>',
        ]);
    }

    public function getTotalAccountCost()
    {
        // ✅ Use CacheManager for consistent caching
        $totalCost = CacheManager::getTotalAccountCost();

        return response()->json(['total_cost' => $totalCost]);
    }
    public function store(Request $request, PurchaseOrderAccountService $intake)
    {
        // Validate the request data (game and cost come from the purchase order line)
        $request->validate(
            [
                'mail'          => 'required|email|unique:accounts,mail',
                'password'      => 'required|string',
                'purchase_order_item_id' => 'required|integer|exists:trader_purchase_order_items,id',
                'region'        => 'required|string|max:2',
                'birthdate'     => 'required|date',
                'login_code'    => 'nullable|string',
                'ps4_primary'   => 'nullable|boolean',
                'ps4_secondary' => 'nullable|boolean',
                'ps5_primary'   => 'nullable|boolean',
                'ps5_secondary' => 'nullable|boolean',
                'ps4_offline1'  => 'nullable|boolean',
                'ps4_offline2'  => 'nullable|boolean',
                'ps5_offline'   => 'nullable|boolean',
                'ps5_offline2'  => 'nullable|boolean',
                'ps5_only'      => 'nullable|boolean',
                'is_full'       => 'nullable|boolean',
            ],
            [
                'mail.required' => 'The email field is required.',
                'mail.email' => 'Please provide a valid email address.',
                'mail.unique' => 'This email address is already in use.',
                'purchase_order_item_id.required' => 'Select a trader, purchase order and game.',
            ]
        );

        $isFull = $request->boolean('is_full');
        $ps5Only = $request->boolean('ps5_only') || $request->has('ps5_only');

        $soldFlags = [
            'ps4_primary' => $request->has('ps4_primary'),
            'ps4_secondary' => $request->has('ps4_secondary'),
            'ps5_primary' => $request->has('ps5_primary'),
            'ps5_secondary' => $request->has('ps5_secondary'),
            'ps4_offline1' => $request->has('ps4_offline1'),
            'ps4_offline2' => $request->has('ps4_offline2'),
            'ps5_offline' => $request->has('ps5_offline'),
        ];

        // Full is a feature flag — stocks always use the normal / PS5-only path
        $stocks = Account::resolveInitialStocks(false, $ps5Only, $soldFlags);

        if ($isFull && !Account::stocksArePristine($stocks)) {
            return response()->json([
                'error' => 'Full sell feature can only be enabled when no account types are already marked sold.',
            ], 422);
        }

        // Create the new account with adjusted stock values; trader / PO / game / cost are stamped from the line
        $account = $intake->createForLine(
            (int) $request->input('purchase_order_item_id'),
            array_merge(
                [
                    'mail'       => $request->mail,
                    'password'   => $request->password,
                    'region'     => $request->region,
                    'birthdate'  => $request->birthdate,
                    'login_code' => $request->login_code,
                    'is_full'    => $isFull,
                ],
                $stocks
            )
        );

        // Check if the account was created successfully
        if ($account) {
            // ✅ No need to manually clear cache - AccountObserver handles it automatically
            return response()->json(array( 'success' => 'Account created and game stock updated successfully!' ));
        }

        // If account creation failed, return an error response
        return response()->json(array( 'error' => 'Failed to create account. Please try again.' ), 500);
    }

    public function edit($id)
    {
        $account = Account::findOrFail($id);
        return response()->json($account);
    }

    public function update(Request $request, $id)
    {
        $account = Account::findOrFail($id);

        $isLinked = $account->hasPurchaseSource();

        $validated = $request->validate([
            'mail' => 'required|email|unique:accounts,mail,' . $id,
            'password' => 'required|string',
            'game_id' => ($isLinked ? 'nullable' : 'required') . '|exists:games,id',
            'region' => 'required|string|max:2',
            'cost' => ($isLinked ? 'nullable' : 'required') . '|numeric',
            'birthdate' => 'required|date',
            // Codes are consumed one per sale, so an account can legitimately run out.
            'login_code' => 'nullable|string',
        ]);

        // Purchase source is permanent; linked accounts also keep the line's game and cost
        $locked = $isLinked ? array('game_id', 'cost') : array();
        $account->update(array_diff_key($validated, array_flip(array_merge(Account::SOURCE_FIELDS, $locked))));

        // Invalidate caches impacted by account update
        CacheManager::invalidateAccounts();
        CacheManager::invalidateGames();

        return response()->json(['success' => 'Account updated successfully!']);
    }

    public function updateStock(Request $request, $id)
    {
        $account = Account::findOrFail($id);

        $validated = $request->validate([
            'ps4_primary_stock' => 'required|integer|min:0',
            'ps4_secondary_stock' => 'required|integer|min:0',
            'ps4_offline_stock' => 'required|integer|min:0',
            'ps5_primary_stock' => 'required|integer|min:0',
            'ps5_secondary_stock' => 'required|integer|min:0',
            'ps5_offline_stock' => 'required|integer|min:0',
            'is_full' => 'nullable|boolean',
        ]);

        $validated['is_full'] = $request->boolean('is_full');

        if ($validated['is_full'] && !Account::stocksArePristine($validated)) {
            return response()->json([
                'error' => 'Full sell feature can only be enabled when stocks match an unsold account (dual 1/1/2 + 1/1/1 or PS5-only 0/0/0 + 1/1/2).',
            ], 422);
        }

        $account->update($validated);

        // Invalidate caches impacted by stock update
        CacheManager::invalidateAccounts();
        CacheManager::invalidateGames();

        return response()->json(['success' => 'Account stock levels updated successfully!']);
    }

    /**
     * Undo a wrong import: remove an unsold account from its purchase order (admin-only, reason required).
     */
    public function removeFromPurchaseOrder(VoidTraderTransactionRequest $request, PurchaseOrderAccountService $accounts, $id)
    {
        $account = Account::findOrFail($id);
        $accounts->remove($account, $request->validated('reason'));

        return response()->json(array(
            'success' => true,
            'message' => "Account {$account->mail} removed from its purchase order.",
        ));
    }

    /**
     * Remove the specified account from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        $account = Account::findOrFail($id);

        if ($account->hasPurchaseSource()) {
            $poNumber = $account->purchaseOrder?->po_number ?? ('#' . $account->purchase_order_id);

            return response()->json([
                'success' => false,
                'message' => "This account is linked to purchase order {$poNumber} and cannot be deleted.",
            ], 422);
        }

        try {
            $account->delete();

            // Invalidate caches impacted by account deletion
            CacheManager::invalidateAccounts();
            CacheManager::invalidateGames();

            return response()->json([
                'success' => true,
                'message' => 'Account deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete account', [
                'account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to delete this account. Please try again or contact support.',
            ], 500);
        }
    }
}
