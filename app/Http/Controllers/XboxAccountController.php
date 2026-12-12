<?php

namespace App\Http\Controllers;

use App\Http\Requests\VoidTraderTransactionRequest;
use App\Models\Game;
use App\Models\Trader;
use App\Models\XboxAccount;
use App\Services\CacheManager;
use App\Services\PurchaseOrderAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class XboxAccountController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (in_array($request->route()?->getActionMethod(), ['index', 'search'], true)) {
                Gate::authorize('view-game-accounts');
            } else {
                Gate::authorize('manage-accounts');
            }

            return $next($request);
        });
    }

    public function index()
    {
        $accounts = XboxAccount::with(['game', 'trader:id,name', 'purchaseOrder:id,po_number'])
            ->orderBy('created_at', 'asc')
            ->paginate(10);
        $games = Game::xbox()->orderBy('title')->get(['id', 'title']);
        $traders = Trader::active()->orderBy('name')->get(['id', 'name']);
        $flags = config('flags.flags');

        return view('manager.xbox_accounts', compact('accounts', 'games', 'traders', 'flags'));
    }

    public function search(Request $request)
    {
        $query = $request->input('search');

        $accounts = XboxAccount::with(['game', 'trader:id,name', 'purchaseOrder:id,po_number'])
            ->where('mail', 'like', "%{$query}%")
            ->orWhereHas('game', function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%");
            })
            ->orderBy('created_at', 'asc')
            ->paginate(20)
            ->appends($request->all());

        $showing = "<div class=\"mb-2 mb-md-0 mobile-results-count\">Showing {$accounts->firstItem()} to {$accounts->lastItem()} of {$accounts->total()} results</div>";

        return response()->json([
            'rows' => view('manager.partials.xbox_account_rows', compact('accounts'))->render(),
            'pagination' => '<div id="search-pagination">'.$showing.$accounts->links('vendor.pagination.bootstrap-5')->render().'</div>',
        ]);
    }

    public function store(Request $request, PurchaseOrderAccountService $intake)
    {
        $request->validate([
            'mail' => 'required|email|unique:xbox_accounts,mail',
            'password' => 'required|string',
            'purchase_order_item_id' => 'required|integer|exists:trader_purchase_order_items,id',
            'region' => 'required|string|max:2',
            'birthdate' => 'required|date',
            'login_code' => 'nullable|string',
            'signin_sold' => 'nullable|boolean',
            'home_sold' => 'nullable|boolean',
            'is_full' => 'nullable|boolean',
        ], [
            'purchase_order_item_id.required' => 'Select a trader, purchase order and game.',
        ]);

        $isFull = $request->boolean('is_full');
        $stocks = XboxAccount::resolveInitialStocks(false, [
            'signin' => $request->boolean('signin_sold'),
            'home' => $request->boolean('home_sold'),
        ]);

        if ($isFull && ! XboxAccount::stocksArePristine($stocks)) {
            return response()->json([
                'error' => 'Full sell feature can only be enabled when sign-in and home stocks are both 1.',
            ], 422);
        }

        try {
            $account = $intake->createForLine((int) $request->input('purchase_order_item_id'), array_merge([
                'mail' => $request->mail,
                'password' => $request->password,
                'region' => $request->region,
                'birthdate' => $request->birthdate,
                'login_code' => $request->login_code,
                'is_full' => $isFull,
            ], $stocks));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Xbox account create failed', ['exception' => $e]);

            return response()->json(['error' => 'Failed to create account. Please try again.'], 500);
        }

        return response()->json(['success' => 'Xbox account created successfully!', 'id' => $account->id]);
    }

    public function edit($id)
    {
        return response()->json(XboxAccount::findOrFail($id));
    }

    public function update(Request $request, $id)
    {
        $account = XboxAccount::findOrFail($id);
        $isLinked = $account->hasPurchaseSource();

        $validated = $request->validate([
            'mail' => 'required|email|unique:xbox_accounts,mail,'.$id,
            'password' => 'required|string',
            'game_id' => ($isLinked ? 'nullable' : 'required').'|exists:games,id',
            'region' => 'required|string|max:2',
            'cost' => ($isLinked ? 'nullable' : 'required').'|numeric',
            'birthdate' => 'required|date',
            'login_code' => 'nullable|string',
        ]);

        if (! empty($validated['game_id'])) {
            $game = Game::findOrFail($validated['game_id']);
            if (! $game->isXbox()) {
                return response()->json(['error' => 'Xbox accounts must link to Xbox games.'], 422);
            }
        }

        $locked = $isLinked ? ['game_id', 'cost'] : [];
        $account->update(array_diff_key($validated, array_flip(array_merge(XboxAccount::SOURCE_FIELDS, $locked))));

        CacheManager::invalidateAccounts();
        CacheManager::invalidateGames();

        return response()->json(['success' => 'Xbox account updated successfully!']);
    }

    public function updateStock(Request $request, $id)
    {
        $account = XboxAccount::findOrFail($id);

        $validated = $request->validate([
            'signin_stock' => 'required|integer|min:0',
            'home_stock' => 'required|integer|min:0',
            'is_full' => 'nullable|boolean',
        ]);
        $validated['is_full'] = $request->boolean('is_full');

        if ($validated['is_full'] && ! XboxAccount::stocksArePristine($validated)) {
            return response()->json([
                'error' => 'Full sell feature can only be enabled when stocks are sign-in 1 and home 1.',
            ], 422);
        }

        $account->update($validated);
        CacheManager::invalidateAccounts();
        CacheManager::invalidateGames();

        return response()->json(['success' => 'Stock updated successfully!']);
    }

    public function destroy($id)
    {
        $account = XboxAccount::findOrFail($id);

        try {
            $account->delete();
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['success' => 'Xbox account deleted successfully!']);
    }

    public function removeFromPurchaseOrder(VoidTraderTransactionRequest $request, PurchaseOrderAccountService $purchaseOrders, $id)
    {
        $account = XboxAccount::findOrFail($id);
        $purchaseOrders->removeXbox($account, $request->validated('reason'));

        return response()->json([
            'success' => true,
            'message' => "Xbox account {$account->mail} removed from its purchase order.",
        ]);
    }
}
