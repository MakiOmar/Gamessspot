<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use App\Models\Game;
use App\Models\GamePosProduct;
use App\Models\TraderPurchaseOrderItem;
use App\Support\LikePattern;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\StoresProfile;
use App\Models\Account;
use App\Models\XboxAccount;
use App\Models\SpecialPrice;
use App\Models\GalleryImage;
use App\Services\ImageUploadService;
use App\Services\XboxOrderSaleService;
use App\Services\CacheManager;

class ManagerController extends Controller
{
    protected $imageUploadService;

    public function __construct(ImageUploadService $imageUploadService)
    {
        $this->imageUploadService = $imageUploadService;
    }
    /**
     * Show the list of games in a table for managers.
     *
     * @return \Illuminate\View\View
     */
    public function showGames()
    {
        return $this->showCatalogList(Game::TYPE_GAME);
    }

    /**
     * Subscriptions edit/add listing (same blade as games).
     */
    public function showSubscriptions()
    {
        return $this->showCatalogList(Game::TYPE_SUBSCRIPTION);
    }

    /**
     * Paginated catalog admin list filtered by product type.
     */
    private function showCatalogList(string $productType)
    {
        $productType = Game::normalizeProductType($productType);
        $page = request()->input('page', 1);
        $listKey = $productType === Game::TYPE_SUBSCRIPTION ? 'subscriptions' : 'all';

        $cacheKey = CacheManager::getGameListingKey($listKey, $page, null);

        $games = CacheManager::getGameListing($listKey, $page, function () use ($productType) {
            return Game::ofProductType($productType)->orderBy('title')->paginate(100);
        }, null);

        $cacheMetadata = CacheManager::getCacheMetadata($cacheKey);
        $fromCache = CacheManager::wasCacheHit($cacheKey);
        $isSubscriptionCatalog = $productType === Game::TYPE_SUBSCRIPTION;
        $pageTitle = $isSubscriptionCatalog ? 'Manager - Subscriptions' : 'Manager - Games';
        $pageHeading = $isSubscriptionCatalog ? 'Subscriptions Management' : 'Games Management';
        $createButtonLabel = $isSubscriptionCatalog ? 'Create Subscription' : 'Create Game';
        $defaultProductType = $productType;
        $searchRoute = $isSubscriptionCatalog
            ? route('manager.subscriptions.search')
            : route('manager.games.search');

        return view('manager.games', compact(
            'games',
            'cacheKey',
            'cacheMetadata',
            'fromCache',
            'productType',
            'isSubscriptionCatalog',
            'pageTitle',
            'pageHeading',
            'createButtonLabel',
            'defaultProductType',
            'searchRoute'
        ));
    }
    // Show the game data for editing
    public function edit($id)
    {
        $game = Game::with('galleryImages')->findOrFail($id);
        $payload = $game->toArray();
        $payload['gallery'] = $game->galleryApiPayload();

        return response()->json($payload);
    }
    /**
     * Fetch a single game by its ID via API.
     *
     * @param int $id The ID of the game.
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGameById($id)
    {
        $gameModel = Game::with('galleryImages')->find($id);
        if (! $gameModel) {
            return response()->json(['error' => 'Game not found'], 404);
        }

        if ($gameModel->isXbox()) {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json(['error' => 'Game not found'], 404);
            }

            $game = DB::table('games')
                ->leftJoin('xbox_accounts', 'xbox_accounts.game_id', '=', 'games.id')
                ->leftJoin('special_prices', function ($join) {
                    $join->on('games.id', '=', 'special_prices.game_id')
                        ->where('special_prices.store_profile_id', '=', 17);
                })
                ->where('games.id', $id)
                ->select(
                    'games.id',
                    'games.title',
                    'games.code',
                    'games.description',
                    'games.excerpt',
                    'games.product_type',
                    'games.console_family',
                    'games.full_price',
                    'games.xbox_image_url',
                    'games.xbox_signin_status',
                    'games.xbox_home_status',
                    'games.created_at',
                    'games.updated_at',
                    DB::raw('COALESCE(special_prices.xbox_signin_price, games.xbox_signin_price) as xbox_signin_price'),
                    DB::raw('COALESCE(special_prices.xbox_home_price, games.xbox_home_price) as xbox_home_price'),
                    DB::raw('COALESCE(SUM(xbox_accounts.signin_stock), 0) as xbox_signin_stock'),
                    DB::raw('COALESCE(SUM(xbox_accounts.home_stock), 0) as xbox_home_stock'),
                    DB::raw('COALESCE(SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END), 0) as xbox_full_stock')
                )
                ->groupBy(
                    'games.id',
                    'games.title',
                    'games.code',
                    'games.description',
                    'games.excerpt',
                    'games.product_type',
                    'games.console_family',
                    'games.full_price',
                    'games.xbox_image_url',
                    'games.created_at',
                    'games.updated_at',
                    'games.xbox_signin_price',
                    'games.xbox_home_price',
                    'games.xbox_signin_status',
                    'games.xbox_home_status',
                    'special_prices.xbox_signin_price',
                    'special_prices.xbox_home_price'
                )
                ->first();
        } else {
            $game = DB::table('games')
                ->leftJoin('accounts', 'accounts.game_id', '=', 'games.id')
                ->leftJoin('special_prices', function ($join) {
                    $join->on('games.id', '=', 'special_prices.game_id')
                        ->where('special_prices.store_profile_id', '=', 17);
                })
                ->where('games.id', $id)
                ->select(
                    'games.id',
                    'games.title',
                    'games.code',
                    'games.description',
                    'games.excerpt',
                    'games.product_type',
                    'games.console_family',
                    'games.full_price',
                    'games.ps4_image_url',
                    'games.ps5_image_url',
                    'games.created_at',
                    'games.updated_at',
                    'games.ps4_primary_status',
                    'games.ps4_secondary_status',
                    'games.ps5_primary_status',
                    'games.ps5_secondary_status',
                    DB::raw("COALESCE(special_prices.ps4_primary_price, games.ps4_primary_price) as ps4_primary_price"),
                    DB::raw("COALESCE(special_prices.ps4_secondary_price, games.ps4_secondary_price) as ps4_secondary_price"),
                    DB::raw("COALESCE(special_prices.ps4_offline_price, games.ps4_offline_price) as ps4_offline_price"),
                    DB::raw("COALESCE(special_prices.ps5_primary_price, games.ps5_primary_price) as ps5_primary_price"),
                    DB::raw("COALESCE(special_prices.ps5_secondary_price, games.ps5_secondary_price) as ps5_secondary_price"),
                    DB::raw("COALESCE(special_prices.ps5_offline_price, games.ps5_offline_price) as ps5_offline_price"),
                    DB::raw('COALESCE(SUM(accounts.ps4_primary_stock), 0) as ps4_primary_stock'),
                    DB::raw('COALESCE(SUM(accounts.ps4_secondary_stock), 0) as ps4_secondary_stock'),
                    DB::raw('COALESCE(SUM(accounts.ps4_offline_stock), 0) as ps4_offline_stock'),
                    DB::raw('COALESCE(SUM(accounts.ps5_primary_stock), 0) as ps5_primary_stock'),
                    DB::raw('COALESCE(SUM(accounts.ps5_secondary_stock), 0) as ps5_secondary_stock'),
                    DB::raw('COALESCE(SUM(accounts.ps5_offline_stock), 0) as ps5_offline_stock'),
                    DB::raw('COALESCE(SUM(CASE WHEN (' . Account::fullSellEligibleSql() . ') THEN 1 ELSE 0 END), 0) as ps4_full_stock'),
                    DB::raw('COALESCE(SUM(CASE WHEN (' . Account::fullSellEligibleSql() . ') THEN 1 ELSE 0 END), 0) as ps5_full_stock')
                )
                ->groupBy(
                    'games.id',
                    'games.title',
                    'games.code',
                    'games.description',
                    'games.excerpt',
                    'games.product_type',
                    'games.console_family',
                    'games.full_price',
                    'games.ps4_image_url',
                    'games.ps5_image_url',
                    'games.created_at',
                    'games.updated_at',
                    'games.ps4_primary_price',
                    'games.ps4_secondary_price',
                    'games.ps4_offline_price',
                    'games.ps5_primary_price',
                    'games.ps5_secondary_price',
                    'games.ps5_offline_price',
                    'games.ps4_primary_status',
                    'games.ps4_secondary_status',
                    'games.ps5_primary_status',
                    'games.ps5_secondary_status',
                    'special_prices.ps4_primary_price',
                    'special_prices.ps4_secondary_price',
                    'special_prices.ps4_offline_price',
                    'special_prices.ps5_primary_price',
                    'special_prices.ps5_secondary_price',
                    'special_prices.ps5_offline_price'
                )
                ->first();
        }

        if (!$game) {
            return response()->json([
                'error' => 'Game not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => array_merge((array) $game, [
                'pos_offers' => (object) (GamePosProduct::shopOffersFor([(int) $game->id])[(int) $game->id] ?? []),
                'gallery' => $gameModel->galleryApiPayload(),
                'reviews' => $gameModel->reviewsApiPayload(),
            ]),
        ]);
    }


    private function clearPaginatedGameCache()
    {
        // Calculate total pages for PS4 and PS5
        $ps4GamesCount = Game::where('ps4_offline_status', true)->where('ps5_offline_status', false)->count();
        $ps5GamesCount = Game::where('ps5_offline_status', true)->where('ps4_offline_status', false)->count();

        $paginationLimit = 10; // Assuming 10 games per page
        $ps4TotalPages   = ceil($ps4GamesCount / $paginationLimit);
        $ps5TotalPages   = ceil($ps5GamesCount / $paginationLimit);

        // ✅ Use CacheManager to invalidate all game caches
        CacheManager::invalidateGames();
    }
    public function update(Request $request, $id)
    {
        $game = Game::findOrFail($id);

        // Validate the request
        $request->validate([
        'title'                => 'required|string|max:255',
        'code'                 => 'required|string|max:255',
        'product_type'         => 'required|in:' . implode(',', Game::PRODUCT_TYPES),
        'console_family'       => 'required|in:' . implode(',', Game::CONSOLE_FAMILIES),
        'full_price'           => 'required|numeric|min:0',
        'xbox_signin_price'    => 'nullable|numeric|min:0',
        'xbox_home_price'      => 'nullable|numeric|min:0',
        'xbox_signin_status'   => 'nullable|boolean',
        'xbox_home_status'     => 'nullable|boolean',
        'ps4_primary_price'    => 'nullable|numeric|min:0',
        'ps4_secondary_price'  => 'nullable|numeric|min:0',
        'ps4_offline_price'    => 'nullable|numeric|min:0',
        'ps5_primary_price'    => 'nullable|numeric|min:0',
        'ps5_secondary_price'  => 'nullable|numeric|min:0',
        'ps5_offline_price'    => 'nullable|numeric|min:0',
        'ps4_image'            => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'ps5_image'            => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'xbox_image'           => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'ps4_primary_status'   => 'nullable|boolean',
        'ps4_secondary_status' => 'nullable|boolean',
        'ps4_offline_status'   => 'nullable|boolean',
        'ps5_primary_status'   => 'nullable|boolean',
        'ps5_secondary_status' => 'nullable|boolean',
        'ps5_offline_status'   => 'nullable|boolean',
        'description'          => 'nullable|string',
        'excerpt'              => 'nullable|string|max:500',
        'is_featured'          => 'nullable|boolean',
        'display_order'        => 'nullable|integer|min:0|max:1000000',
        'gallery_images'       => 'nullable|array|max:' . GalleryImage::MAX_PER_PRODUCT,
        'gallery_images.*'     => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'delete_gallery_ids'   => 'nullable|array',
        'delete_gallery_ids.*' => 'integer',
        ]);

        $data = $request->except('_token', 'ps4_image', 'ps5_image', 'xbox_image', 'gallery_images', 'delete_gallery_ids');
        $data['description'] = Game::sanitizeDescription($request->input('description'));
        $excerpt = trim((string) $request->input('excerpt', ''));
        $data['excerpt'] = $excerpt !== '' ? $excerpt : null;
        $data['is_featured'] = $request->boolean('is_featured');
        $data['display_order'] = $request->filled('display_order') ? (int) $request->input('display_order') : null;
        $data['console_family'] = Game::normalizeConsoleFamily($data['console_family'] ?? null);
        if ($blocked = $this->xboxFamilyChangeBlocked($game, $data['console_family'])) {
            return $blocked;
        }
        $data['xbox_signin_status'] = $request->boolean('xbox_signin_status');
        $data['xbox_home_status'] = $request->boolean('xbox_home_status');
        foreach (['ps4_primary_status', 'ps4_secondary_status', 'ps4_offline_status', 'ps5_primary_status', 'ps5_secondary_status', 'ps5_offline_status'] as $statusField) {
            $data[$statusField] = $request->boolean($statusField);
        }
        $data = $this->normalizeOfferPrices($data);

        foreach (['ps4', 'ps5', 'xbox'] as $platform) {
            $newPath = $this->storePlatformImage($request, $platform, $game->{"{$platform}_image_url"});
            if ($newPath !== null) {
                $data["{$platform}_image_url"] = $newPath;
            }
        }

        // Update the game with new data
        $game->update($data);
        $game->deleteGalleryIds($request->input('delete_gallery_ids', []));
        $this->syncGameGallery($game, $request);

        // Clear the cache after updating the game
        $this->clearPaginatedGameCache();

        return response()->json(['message' => 'Game updated successfully!']);
    }
    /**
     * Delete a game and related assets.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        $game = Game::findOrFail($id);

        if (TraderPurchaseOrderItem::where('game_id', $game->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This game is used in trader purchase orders and cannot be deleted.',
            ], 422);
        }

        try {
            DB::transaction(function () use ($game) {
                // Delete associated images if they exist
                if (!empty($game->ps4_image_url) && file_exists(public_path($game->ps4_image_url))) {
                    @unlink(public_path($game->ps4_image_url));
                }

                if (!empty($game->ps5_image_url) && file_exists(public_path($game->ps5_image_url))) {
                    @unlink(public_path($game->ps5_image_url));
                }

                $game->galleryImages()->get()->each->delete();
                $game->delete();
            });

            // Invalidate caches impacted by this deletion
            CacheManager::invalidateGames();
            CacheManager::invalidateAccounts();

            return response()->json([
                'success' => true,
                'message' => 'Game deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to delete this game. Please try again or contact support.',
            ], 500);
        }
    }
    /**
     * Store an uploaded PS4/PS5 cover as WebP scaled down to Game::IMAGE_MAX_WIDTH,
     * removing the replaced file only after the new one is saved.
     *
     * @return string|null New public-relative path, or null when no file was uploaded
     */
    private function storePlatformImage(Request $request, string $platform, ?string $previousPath = null): ?string
    {
        $field = "{$platform}_image";
        if (!$request->hasFile($field)) {
            return null;
        }

        $newPath = $this->imageUploadService->upload(
            $request->file($field),
            "assets/{$platform}",
            Game::IMAGE_MAX_WIDTH,
            ImageUploadService::WEBP_LOSSLESS
        );

        if (!empty($previousPath) && $previousPath !== $newPath && is_file(public_path($previousPath))) {
            @unlink(public_path($previousPath));
        }

        return $newPath;
    }

    private function xboxFamilyChangeBlocked(?Game $existing, string $family): ?\Illuminate\Http\JsonResponse
    {
        $wasXbox = $existing?->isXbox() ?? false;
        if (XboxOrderSaleService::enabled() || $wasXbox === ($family === Game::CONSOLE_XBOX)) {
            return null;
        }

        return response()->json(['message' => 'Xbox is not available.'], 422);
    }

    /**
     * Blank price inputs arrive as null (ConvertEmptyStringsToNull) while the
     * columns are NOT NULL with default 0 — treat blank as "not sold" = 0.
     */
    private function normalizeOfferPrices(array $data): array
    {
        foreach ([
            'xbox_signin_price',
            'xbox_home_price',
            'ps4_primary_price',
            'ps4_secondary_price',
            'ps4_offline_price',
            'ps5_primary_price',
            'ps5_secondary_price',
            'ps5_offline_price',
        ] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = 0;
            }
        }

        return $data;
    }

    private function syncGameGallery(Game $game, Request $request): void
    {
        $game->syncGalleryFromRequest(
            $request,
            $this->imageUploadService,
            Game::IMAGE_MAX_WIDTH,
            ImageUploadService::WEBP_LOSSLESS
        );
    }
    public function store(Request $request)
    {
        // Validate the request
        $validatedData = $request->validate([
        'title'                => 'required|string|max:255',
        'code'                 => 'required|string|max:255',
        'product_type'         => 'required|in:' . implode(',', Game::PRODUCT_TYPES),
        'console_family'       => 'required|in:' . implode(',', Game::CONSOLE_FAMILIES),
        'full_price'           => 'required|numeric|min:0',
        'xbox_signin_price'    => 'nullable|numeric|min:0',
        'xbox_home_price'      => 'nullable|numeric|min:0',
        'xbox_signin_status'   => 'nullable|boolean',
        'xbox_home_status'     => 'nullable|boolean',
        'ps4_primary_price'    => 'nullable|numeric|min:0',
        'ps4_secondary_price'  => 'nullable|numeric|min:0',
        'ps4_offline_price'    => 'nullable|numeric|min:0',
        'ps5_primary_price'    => 'nullable|numeric|min:0',
        'ps5_secondary_price'  => 'nullable|numeric|min:0',
        'ps5_offline_price'    => 'nullable|numeric|min:0',
        'ps4_image'            => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'ps5_image'            => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'xbox_image'           => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        'ps4_primary_status'   => 'nullable|boolean',
        'ps4_secondary_status' => 'nullable|boolean',
        'ps4_offline_status'   => 'nullable|boolean',
        'ps5_primary_status'   => 'nullable|boolean',
        'ps5_secondary_status' => 'nullable|boolean',
        'ps5_offline_status'   => 'nullable|boolean',
        'description'          => 'nullable|string',
        'excerpt'              => 'nullable|string|max:500',
        'is_featured'          => 'nullable|boolean',
        'display_order'        => 'nullable|integer|min:0|max:1000000',
        'gallery_images'       => 'nullable|array|max:' . GalleryImage::MAX_PER_PRODUCT,
        'gallery_images.*'     => 'nullable|image:allow_svg|mimes:webp,jpeg,png,jpg,gif,svg|max:2048',
        ]);
        $validatedData['description'] = Game::sanitizeDescription($request->input('description'));
        $excerpt = trim((string) $request->input('excerpt', ''));
        $validatedData['excerpt'] = $excerpt !== '' ? $excerpt : null;
        $validatedData['is_featured'] = $request->boolean('is_featured');
        $validatedData['display_order'] = $request->filled('display_order') ? (int) $request->input('display_order') : null;
        $validatedData['console_family'] = Game::normalizeConsoleFamily($validatedData['console_family'] ?? null);
        if ($blocked = $this->xboxFamilyChangeBlocked(null, $validatedData['console_family'])) {
            return $blocked;
        }
        $validatedData['xbox_signin_status'] = $request->boolean('xbox_signin_status');
        $validatedData['xbox_home_status'] = $request->boolean('xbox_home_status');
        foreach (['ps4_primary_status', 'ps4_secondary_status', 'ps4_offline_status', 'ps5_primary_status', 'ps5_secondary_status', 'ps5_offline_status'] as $statusField) {
            $validatedData[$statusField] = $request->boolean($statusField);
        }
        unset($validatedData['gallery_images'], $validatedData['ps4_image'], $validatedData['ps5_image'], $validatedData['xbox_image']);
        $validatedData = $this->normalizeOfferPrices($validatedData);

        foreach (['ps4', 'ps5', 'xbox'] as $platform) {
            $newPath = $this->storePlatformImage($request, $platform);
            if ($newPath !== null) {
                $validatedData["{$platform}_image_url"] = $newPath;
            }
        }

        // Create the new game
        $game = Game::create($validatedData);
        $this->syncGameGallery($game, $request);

        // Clear cache
        $this->clearPaginatedGameCache();

        return response()->json(['message' => 'Game created successfully!']);
    }



    /**
     * Fetch games with dynamic stock based on the $n argument.
     *
     * @param int $n
     * @return \Illuminate\View\View
     */
    public function getGamesByPlatform($n, string $productType = Game::TYPE_GAME)
    {
        $productType = Game::normalizeProductType($productType);
        $page = request()->input('page', 1);

        $user = Auth::user();
        $storeProfileId = $user->store_profile_id;

        $platform = $n == 4 ? 'ps4' : 'ps5';
        $cachePlatform = $productType === Game::TYPE_SUBSCRIPTION
            ? "{$platform}_subscription"
            : $platform;
        $cacheKey = CacheManager::getGameListingKey($cachePlatform, $page, $storeProfileId);

        $psGames = CacheManager::getGameListing($cachePlatform, $page, function () use ($n, $productType) {
            return $this->fetchGamesByPlatform($n, $productType);
        }, $storeProfileId);

        $offline_stock   = "ps{$n}_offline_stock";
        $primary_stock   = "ps{$n}_primary_stock";
        $this->isPrimaryActive($psGames, $primary_stock, $offline_stock, $n);

        $storeProfiles = StoresProfile::all();

        $cacheMetadata = CacheManager::getCacheMetadata($cacheKey);
        $fromCache = CacheManager::wasCacheHit($cacheKey);

        $isSubscription = $productType === Game::TYPE_SUBSCRIPTION;
        $pageTitle = $isSubscription
            ? "Manager - PS{$n} Subscriptions"
            : "Manager - Games";
        $pageHeading = $isSubscription
            ? "PS{$n} Subscriptions"
            : null;
        $pageDescription = $isSubscription
            ? 'Sell PlayStation Plus and other subscription account shares.'
            : null;
        $searchRoute = $isSubscription
            ? ($n == 4 ? route('manager.subscriptions.search.ps4') : route('manager.subscriptions.search.ps5'))
            : ($n == 4 ? route('manager.games.search.ps4') : route('manager.games.search.ps5'));

        return view('manager.games_listings', compact(
            'psGames',
            'n',
            'storeProfiles',
            'cacheKey',
            'cacheMetadata',
            'fromCache',
            'pageTitle',
            'pageHeading',
            'pageDescription',
            'searchRoute',
            'productType'
        ));
    }
    
    /**
     * Fetch games by platform (extracted for caching)
     *
     * @param int $n
     * @param string $productType
     * @return \Illuminate\Support\Collection
     */
    private function fetchGamesByPlatform($n, string $productType = Game::TYPE_GAME)
    {
        $productType = Game::normalizeProductType($productType);
        // Get the current user
        $user = Auth::user();
        $storeProfileId = $user->store_profile_id;

        // Determine the stock and image fields based on the $n value
        $offline_stock   = "ps{$n}_offline_stock";
        $primary_stock   = "ps{$n}_primary_stock";
        $secondary_stock = "ps{$n}_secondary_stock";

        $offline_status   = "ps{$n}_offline_status";
        $primary_status   = "ps{$n}_primary_status";
        $secondary_status = "ps{$n}_secondary_status";

        $offline_price   = "ps{$n}_offline_price";
        $primary_price   = "ps{$n}_primary_price";
        $secondary_price = "ps{$n}_secondary_price";

        $image_url       = "ps{$n}_image_url";

        // Fetch games and their special prices if the user has a store profile
        return DB::table('accounts')
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                "games.{$image_url}",
                "games.{$offline_status}",
                "games.{$primary_status}",
                "games.{$secondary_status}",
                DB::raw("COALESCE(special_prices.ps{$n}_primary_price, games.ps{$n}_primary_price) as ps{$n}_primary_price"),
                DB::raw("COALESCE(special_prices.ps{$n}_secondary_price, games.ps{$n}_secondary_price) as ps{$n}_secondary_price"),
                DB::raw("COALESCE(special_prices.ps{$n}_offline_price, games.ps{$n}_offline_price) as ps{$n}_offline_price"),
                // Full-feature accounts still contribute to per-slot inventory
                DB::raw("SUM(accounts.{$offline_stock}) as {$offline_stock}"),
                DB::raw("SUM(accounts.{$primary_stock}) as {$primary_stock}"),
                DB::raw("SUM(accounts.{$secondary_stock}) as {$secondary_stock}"),
                DB::raw("SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) as ps{$n}_full_stock")
            )
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->leftJoin('special_prices', function ($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id')
                    ->where('special_prices.store_profile_id', '=', $storeProfileId);
            })
            ->where('games.product_type', $productType)
            ->where(function ($q) {
                $q->where('games.console_family', Game::CONSOLE_PLAYSTATION)
                    ->orWhereNull('games.console_family')
                    ->orWhere('games.console_family', '');
            })
            ->groupBy(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                "games.{$image_url}",
                "games.{$offline_status}",
                "games.{$primary_status}",
                "games.{$secondary_status}",
                "games.{$offline_price}",
                "games.{$primary_price}",
                "games.{$secondary_price}",
                "special_prices.ps{$n}_primary_price",
                "special_prices.ps{$n}_secondary_price",
                "special_prices.ps{$n}_offline_price",
            )
            ->havingRaw("SUM(accounts.{$offline_stock}) > 0 OR SUM(accounts.{$primary_stock}) > 0 OR SUM(accounts.{$secondary_stock}) > 0 OR SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) > 0")
            ->get();
    }

    public function showXboxGames()
    {
        return $this->getXboxGamesByPlatform(Game::TYPE_GAME);
    }

    public function showXboxSubscriptions()
    {
        return $this->getXboxGamesByPlatform(Game::TYPE_SUBSCRIPTION);
    }

    public function searchXboxGames(Request $request)
    {
        return $this->searchXboxPlatformListings($request, Game::TYPE_GAME);
    }

    public function searchXboxSubscriptions(Request $request)
    {
        return $this->searchXboxPlatformListings($request, Game::TYPE_SUBSCRIPTION);
    }

    public function getXboxGamesByPlatform(string $productType = Game::TYPE_GAME)
    {
        $productType = Game::normalizeProductType($productType);
        $user = Auth::user();
        $storeProfileId = $user->store_profile_id;
        $psGames = $this->fetchXboxGamesByPlatform($productType, $storeProfileId);
        $storeProfiles = StoresProfile::all();
        $n = 'xbox';
        $isSubscription = $productType === Game::TYPE_SUBSCRIPTION;
        $pageTitle = $isSubscription ? 'Manager - Xbox Subscriptions' : 'Manager - Xbox Games';
        $pageHeading = $isSubscription ? 'Xbox Subscriptions' : 'Xbox Games';
        $pageDescription = $isSubscription
            ? 'Sell Xbox subscription account shares.'
            : 'Sell Xbox sign-in, home, and full accounts.';
        $searchRoute = $isSubscription
            ? route('manager.subscriptions.search.xbox')
            : route('manager.games.search.xbox');
        $consoleFamily = Game::CONSOLE_XBOX;

        return view('manager.games_listings', compact(
            'psGames',
            'n',
            'storeProfiles',
            'pageTitle',
            'pageHeading',
            'pageDescription',
            'searchRoute',
            'productType',
            'consoleFamily'
        ));
    }

    private function fetchXboxGamesByPlatform(string $productType, ?int $storeProfileId)
    {
        return DB::table('xbox_accounts')
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                'games.xbox_image_url as image_url',
                'games.xbox_signin_status as signin_status',
                'games.xbox_home_status as home_status',
                DB::raw('COALESCE(special_prices.xbox_signin_price, games.xbox_signin_price) as signin_price'),
                DB::raw('COALESCE(special_prices.xbox_home_price, games.xbox_home_price) as home_price'),
                DB::raw('SUM(xbox_accounts.signin_stock) as signin_stock'),
                DB::raw('SUM(xbox_accounts.home_stock) as home_stock'),
                DB::raw('SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END) as full_stock')
            )
            ->join('games', 'xbox_accounts.game_id', '=', 'games.id')
            ->leftJoin('special_prices', function ($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id')
                    ->where('special_prices.store_profile_id', '=', $storeProfileId);
            })
            ->where('games.product_type', $productType)
            ->where('games.console_family', Game::CONSOLE_XBOX)
            ->groupBy(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                'games.xbox_image_url',
                'games.xbox_signin_status',
                'games.xbox_home_status',
                'games.xbox_signin_price',
                'games.xbox_home_price',
                'special_prices.xbox_signin_price',
                'special_prices.xbox_home_price'
            )
            ->havingRaw('SUM(xbox_accounts.signin_stock) > 0 OR SUM(xbox_accounts.home_stock) > 0 OR SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END) > 0')
            ->get();
    }

    private function searchXboxPlatformListings(Request $request, string $productType)
    {
        $term = trim((string) $request->input('query', ''));
        $storeProfileId = Auth::user()->store_profile_id;
        $games = $this->fetchXboxGamesByPlatform($productType, $storeProfileId);
        if ($term !== '') {
            $lower = mb_strtolower($term);
            $games = $games->filter(function ($game) use ($lower) {
                return str_contains(mb_strtolower((string) $game->title), $lower)
                    || str_contains(mb_strtolower((string) $game->code), $lower);
            })->values();
        }

        $n = 'xbox';
        $consoleFamily = Game::CONSOLE_XBOX;
        $html = '';
        foreach ($games as $game) {
            $html .= view('manager.partials.xbox_game_card', ['game' => $game, 'platform' => 'xbox'])->render();
        }

        return response($html);
    }

    /**
     * Fetch PS4 games that have at least one account with offline stock = 0 and primary stock > 0.
     *
     * @param int|null $storeProfileId
     * @return \Illuminate\Support\Collection
     */
    private function fetchWooCommerceEligiblePS4Games(?int $storeProfileId)
    {
        return DB::table('accounts')
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.ps4_image_url',
                'games.ps4_offline_status',
                'games.ps4_primary_status',
                'games.ps4_secondary_status',
                DB::raw('COALESCE(special_prices.ps4_primary_price, games.ps4_primary_price) as ps4_primary_price'),
                DB::raw('COALESCE(special_prices.ps4_secondary_price, games.ps4_secondary_price) as ps4_secondary_price'),
                DB::raw('COALESCE(special_prices.ps4_offline_price, games.ps4_offline_price) as ps4_offline_price'),
                DB::raw('SUM(accounts.ps4_offline_stock) as ps4_offline_stock'),
                DB::raw('SUM(accounts.ps4_primary_stock) as ps4_primary_stock'),
                DB::raw('SUM(accounts.ps4_secondary_stock) as ps4_secondary_stock')
            )
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->leftJoin('special_prices', function ($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id');

                if ($storeProfileId !== null) {
                    $join->where('special_prices.store_profile_id', '=', $storeProfileId);
                } else {
                    // No store: base prices only. Joining every store's row would duplicate games and multiply SUM(stock).
                    $join->whereRaw('1 = 0');
                }
            })
            ->where('games.product_type', Game::TYPE_GAME)
            ->where('accounts.ps4_offline_stock', '=', 0)
            ->where('accounts.ps4_primary_stock', '>', 0)
            ->groupBy(
                'games.id',
                'games.title',
                'games.code',
                'games.ps4_image_url',
                'games.ps4_offline_status',
                'games.ps4_primary_status',
                'games.ps4_secondary_status',
                'games.ps4_offline_price',
                'games.ps4_primary_price',
                'games.ps4_secondary_price',
                'special_prices.ps4_primary_price',
                'special_prices.ps4_secondary_price',
                'special_prices.ps4_offline_price'
            )
            ->orderBy('games.title')
            ->get();
    }
    protected function isPrimaryActive(&$psGames, $primary_stock, $offline_stock, $n)
    {
        // PS5 always has primary active
        if ( 5 === $n ) {
            foreach ( $psGames as $game ) {
                $game->is_primary_active = true;
            }
            return;
        }

        // Optimize: Get all game IDs at once
        $gameIds = $psGames->pluck('id')->toArray();

        // Single query to get oldest accounts for all games with offline=0 and primary>0
        $oldestAccounts = DB::table('accounts')
            ->select('game_id', DB::raw('MIN(created_at) as oldest_created_at'))
            ->whereIn('game_id', $gameIds)
            ->where($offline_stock, 0)
            ->where($primary_stock, '>', 0)
            ->groupBy('game_id')
            ->pluck('oldest_created_at', 'game_id');

        // Map the results to games
        foreach ( $psGames as $game ) {
            $game->is_primary_active = isset($oldestAccounts[ $game->id ]);
        }
    }
    /**
     * Toggle whether a game is featured in the public catalog.
     */
    public function toggleFeatured($id)
    {
        $game = Game::findOrFail($id);
        $game->is_featured = ! $game->is_featured;
        $game->save();

        CacheManager::invalidateGames();

        return response()->json([
            'success' => true,
            'is_featured' => (bool) $game->is_featured,
            'message' => $game->is_featured ? 'Game marked as featured.' : 'Game removed from featured.',
        ]);
    }

    /**
     * Fetch featured games for both PS4 and PS5 (limited list, not paginated).
     *
     * Query: count (default 10, max 50), product_type (game|subscription)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFeaturedGamesApi()
    {
        $count = $this->resolveFeaturedCount();

        return response()->json(array(
            'count' => $count,
            '4'     => $this->listGamesByPlatformApi(4, true, $count),
            '5'     => $this->listGamesByPlatformApi(5, true, $count),
        ));
    }

    /**
     * Fetch featured games for a platform (same payload as platform catalog).
     * Optional query `count` returns a limited list instead of pagination.
     *
     * @param int $platform
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFeaturedGamesByPlatformApi($platform)
    {
        if (strtolower((string) $platform) === 'xbox') {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json(['error' => 'Xbox is not available.'], 404);
            }

            if (request()->has('count')) {
                $count = $this->resolveFeaturedCount();

                return response()->json([
                    'count' => $count,
                    'data' => $this->listXboxGamesByPlatformApi(true, $count),
                ]);
            }

            return $this->paginateXboxGamesByPlatformApi(true);
        }

        $platform = (int) $platform;

        if ( ! in_array( $platform, array( 4, 5 ), true ) ) {
            return response()->json( array( 'error' => 'Invalid platform. Use 4 for PS4, 5 for PS5, or xbox.' ), 400 );
        }

        if ( request()->has('count') ) {
            $count = $this->resolveFeaturedCount();

            return response()->json(array(
                'count' => $count,
                'data'  => $this->listGamesByPlatformApi($platform, true, $count),
            ));
        }

        return $this->paginateGamesByPlatformApi($platform, true);
    }

    /**
     * Get games by platform (PS4, PS5, or Xbox) via API with detailed availability for each type.
     *
     * @param int|string $platform 4|5|xbox
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGamesByPlatformApi($platform)
    {
        if (strtolower((string) $platform) === 'xbox') {
            if (! XboxOrderSaleService::enabled()) {
                return response()->json(['error' => 'Xbox is not available.'], 404);
            }

            return $this->paginateXboxGamesByPlatformApi(false);
        }

        return $this->paginateGamesByPlatformApi((int) $platform, false);
    }

    /**
     * Clamp featured list size from the count query param.
     */
    private function resolveFeaturedCount(): int
    {
        $count = (int) request()->input('count', 10);

        return max(1, min(50, $count));
    }

    /**
     * Limited (non-paginated) platform catalog items for featured lists.
     *
     * @return array<int, array<string, mixed>>
     */
    private function listGamesByPlatformApi(int $platform, bool $featuredOnly, int $limit): array
    {
        $result = $this->paginateGamesByPlatformApi($platform, $featuredOnly, $limit);

        return is_array($result) ? $result : array();
    }

    /**
     * Shared platform catalog query + transform for all / featured games.
     *
     * When $limit is set, returns a plain array of transformed items (no pagination).
     * When $limit is null, returns a JsonResponse with a Laravel paginator.
     *
     * @param int      $platform
     * @param bool     $featuredOnly
     * @param int|null $limit
     * @return \Illuminate\Http\JsonResponse|array
     */
    private function paginateGamesByPlatformApi(int $platform, bool $featuredOnly = false, ?int $limit = null)
    {
        // Validate the platform input (should be 4 or 5)
        if ( ! in_array( $platform, array( 4, 5 ), true ) ) {
            return response()->json( array( 'error' => 'Invalid platform. Use 4 for PS4 or 5 for PS5.' ), 400 );
        }

        $productType = Game::normalizeProductType(request()->input('product_type', Game::TYPE_GAME));

        $image_url        = "ps{$platform}_image_url";
        $offline_price    = "ps{$platform}_offline_price";
        $primary_price    = "ps{$platform}_primary_price";
        $secondary_price  = "ps{$platform}_secondary_price";
        $offline_status   = "ps{$platform}_offline_status";
        $primary_status   = "ps{$platform}_primary_status";
        $secondary_status = "ps{$platform}_secondary_status";

        // Store profile ID for special prices
        $storeProfileId = 17;

        // Fetch all games that have any stock for this platform
        // Join with special_prices table to get store-specific prices
        $psGamesQuery = DB::table( 'accounts' )
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.excerpt',
                "games.{$image_url} as image_url",
                // Use special prices if available, fallback to games table prices
                DB::raw( "COALESCE(special_prices.{$offline_price}, games.{$offline_price}) as offline_price" ),
                DB::raw( "COALESCE(special_prices.{$primary_price}, games.{$primary_price}) as primary_price" ),
                DB::raw( "COALESCE(special_prices.{$secondary_price}, games.{$secondary_price}) as secondary_price" ),
                'games.full_price',
                "games.{$offline_status} as offline_status",
                "games.{$primary_status} as primary_status",
                "games.{$secondary_status} as secondary_status",
                DB::raw( "SUM(accounts.ps{$platform}_offline_stock) as total_offline_stock" ),
                DB::raw( "SUM(accounts.ps{$platform}_primary_stock) as total_primary_stock" ),
                DB::raw( "SUM(accounts.ps{$platform}_secondary_stock) as total_secondary_stock" ),
                DB::raw( "SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) as total_full_stock" )
            )
            ->join( 'games', 'accounts.game_id', '=', 'games.id' )
            ->leftJoin( 'special_prices', function($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id')
                     ->where('special_prices.store_profile_id', '=', $storeProfileId)
                     ->where('special_prices.is_available', '=', 1);
            })
            ->where('games.product_type', $productType)
            ->where(function ($q) {
                $q->where('games.console_family', Game::CONSOLE_PLAYSTATION)
                    ->orWhereNull('games.console_family')
                    ->orWhere('games.console_family', '');
            });

        if ( $featuredOnly ) {
            $psGamesQuery->where('games.is_featured', 1);
        }

        // Shop search on title or code, applied before pagination so totals and pages match the results.
        $term = mb_substr( trim( (string) request()->input( 'q', request()->input( 'search', '' ) ) ), 0, 120 );
        if ( '' !== $term ) {
            $pattern = LikePattern::contains( $term );
            $psGamesQuery->where( function ( $query ) use ( $pattern ) {
                $query->where( 'games.title', 'like', $pattern )->orWhere( 'games.code', 'like', $pattern );
            } );
        }

        $psGamesQuery
            ->groupBy(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.excerpt',
                'games.full_price',
                "games.{$image_url}",
                "special_prices.{$offline_price}",
                "games.{$offline_price}",
                "special_prices.{$primary_price}",
                "games.{$primary_price}",
                "special_prices.{$secondary_price}",
                "games.{$secondary_price}",
                "games.{$offline_status}",
                "games.{$primary_status}",
                "games.{$secondary_status}"
            );

        // in_stock_only narrows "any stock" to offers a shop customer can actually buy.
        $psGamesQuery->havingRaw(
            request()->boolean('in_stock_only')
                ? $this->sellableOffersHavingSql( $platform )
                : "SUM(accounts.ps{$platform}_offline_stock) > 0 OR SUM(accounts.ps{$platform}_primary_stock) > 0 OR SUM(accounts.ps{$platform}_secondary_stock) > 0 OR SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) > 0"
        );

        // Manual display order first (lower = earlier), then unordered games newest first; id keeps pages stable.
        $psGamesQuery
            ->orderByRaw( 'games.display_order IS NULL' )
            ->orderBy( 'games.display_order' )
            ->orderByDesc( 'games.id' );

        // Limited list (featured combined / count=N) vs paginated catalog
        if ( null !== $limit ) {
            $psGamesRows = $psGamesQuery->limit( $limit )->get();
            $gameIds     = $psGamesRows->pluck('id')->toArray();
        } else {
            $psGames = $psGamesQuery->paginate( 20 )->withQueryString();
            $gameIds = $psGames->pluck('id')->toArray();
        }

        $ratingByGameId = array();
        if ( ! empty( $gameIds ) ) {
            $ratingByGameId = DB::table('reviews')
                ->selectRaw('reviewable_id, AVG(stars) as average, COUNT(*) as count')
                ->where('reviewable_type', (new Game())->getMorphClass())
                ->where('status', \App\Models\Review::STATUS_APPROVED)
                ->whereIn('reviewable_id', $gameIds)
                ->groupBy('reviewable_id')
                ->get()
                ->keyBy('reviewable_id');
        }

        // For PS4 primary, pre-fetch accounts with offline=0 and primary>0 to avoid N+1
        $ps4PrimaryAvailableGames = array();
        if ( 4 === $platform && ! empty( $gameIds ) ) {
            $ps4PrimaryAvailableGames = DB::table('accounts')
                ->select('game_id')
                ->whereIn('game_id', $gameIds)
                ->where('ps4_offline_stock', 0)
                ->where('ps4_primary_stock', '>', 0)
                ->groupBy('game_id')
                ->pluck('game_id')
                ->toArray();
        }

        $posOffersByGameId = GamePosProduct::shopOffersFor( array_map( 'intval', $gameIds ) );

        $mapGame = function ($game) use ($platform, $ps4PrimaryAvailableGames, $ratingByGameId, $posOffersByGameId) {
            $types = array(
                'primary'   => $this->calculateTypeAvailability( $game->id, $platform, 'primary', $game, $ps4PrimaryAvailableGames ),
                'secondary' => $this->calculateTypeAvailability( $game->id, $platform, 'secondary', $game, $ps4PrimaryAvailableGames ),
                'full'      => $this->calculateTypeAvailability( $game->id, $platform, 'full', $game, $ps4PrimaryAvailableGames ),
            );

            $rating = $ratingByGameId[$game->id] ?? null;

            $excerpt = trim( (string) ( $game->excerpt ?? '' ) );

            return array(
                'id'              => $game->id,
                'title'           => $game->title,
                'code'            => $game->code,
                'product_type'    => $game->product_type,
                'excerpt'         => $excerpt !== '' ? $excerpt : null,
                'image_url'       => $game->image_url,
                'types'           => $types,
                'pos_offers'      => (object) array_intersect_key(
                    $posOffersByGameId[(int) $game->id] ?? array(),
                    array( (string) $platform => true )
                ),
                'rating_average'  => $rating ? round((float) $rating->average, 1) : 0,
                'rating_count'    => $rating ? (int) $rating->count : 0,
            );
        };

        // Limited featured list: return plain item arrays (caller wraps JSON)
        if ( null !== $limit ) {
            return $psGamesRows->map( $mapGame )->values()->all();
        }

        // Transform the data to include availability information for each type
        $transformed_games = $psGames->getCollection()->map( $mapGame );

        // Set the transformed collection back to the paginator
        $psGames->setCollection( $transformed_games );

        // Automatic debug data for WooCommerce game (ID 138) — platform catalog only
        if ( ! $featuredOnly && $platform === 4 ) {
            $debugGameId  = 138;
            $gameIsPresent = in_array( $debugGameId, $gameIds, true );

            $accountBaseQuery = Account::query()->where('game_id', $debugGameId);

            $debugData = array(
                'aggregates_all' => (clone $accountBaseQuery)
                    ->selectRaw('
                        SUM(ps4_offline_stock) as ps4_offline_stock,
                        SUM(ps4_primary_stock) as ps4_primary_stock,
                        SUM(ps4_secondary_stock) as ps4_secondary_stock,
                        SUM(ps5_offline_stock) as ps5_offline_stock,
                        SUM(ps5_primary_stock) as ps5_primary_stock,
                        SUM(ps5_secondary_stock) as ps5_secondary_stock
                    ')
                    ->first(),
                'accounts_all' => (clone $accountBaseQuery)
                    ->orderBy('id')
                    ->get(array(
                        'id',
                        'ps4_offline_stock',
                        'ps4_primary_stock',
                        'ps4_secondary_stock',
                        'ps5_offline_stock',
                        'ps5_primary_stock',
                        'ps5_secondary_stock',
                    )),
                'accounts_wc_candidates' => (clone $accountBaseQuery)
                    ->where('ps4_offline_stock', '=', 0)
                    ->where('ps4_primary_stock', '>', 0)
                    ->orderBy('id')
                    ->get(array(
                        'id',
                        'ps4_offline_stock',
                        'ps4_primary_stock',
                    )),
            );

            if ( $gameIsPresent ) {
                $responsePayload = $psGames->toArray();
                $responsePayload['debug'] = $debugData;

                return response()->json( $responsePayload );
            }
        }

        return response()->json( $psGames );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listXboxGamesByPlatformApi(bool $featuredOnly, int $limit): array
    {
        $result = $this->paginateXboxGamesByPlatformApi($featuredOnly, $limit);

        return is_array($result) ? $result : [];
    }

    /**
     * Xbox catalog: types signin / home / full.
     *
     * @return \Illuminate\Http\JsonResponse|array
     */
    private function paginateXboxGamesByPlatformApi(bool $featuredOnly = false, ?int $limit = null)
    {
        $productType = Game::normalizeProductType(request()->input('product_type', Game::TYPE_GAME));
        $storeProfileId = 17;

        $query = DB::table('xbox_accounts')
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.excerpt',
                'games.xbox_image_url as image_url',
                DB::raw('COALESCE(special_prices.xbox_signin_price, games.xbox_signin_price) as signin_price'),
                DB::raw('COALESCE(special_prices.xbox_home_price, games.xbox_home_price) as home_price'),
                'games.full_price',
                'games.xbox_signin_status as signin_status',
                'games.xbox_home_status as home_status',
                DB::raw('SUM(xbox_accounts.signin_stock) as total_signin_stock'),
                DB::raw('SUM(xbox_accounts.home_stock) as total_home_stock'),
                DB::raw('SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END) as total_full_stock')
            )
            ->join('games', 'xbox_accounts.game_id', '=', 'games.id')
            ->leftJoin('special_prices', function ($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id')
                    ->where('special_prices.store_profile_id', '=', $storeProfileId)
                    ->where('special_prices.is_available', '=', 1);
            })
            ->where('games.product_type', $productType)
            ->where('games.console_family', Game::CONSOLE_XBOX);

        if ($featuredOnly) {
            $query->where('games.is_featured', 1);
        }

        $term = mb_substr(trim((string) request()->input('q', request()->input('search', ''))), 0, 120);
        if ($term !== '') {
            $pattern = LikePattern::contains($term);
            $query->where(function ($q) use ($pattern) {
                $q->where('games.title', 'like', $pattern)->orWhere('games.code', 'like', $pattern);
            });
        }

        $query->groupBy(
            'games.id',
            'games.title',
            'games.code',
            'games.product_type',
            'games.excerpt',
            'games.full_price',
            'games.xbox_image_url',
            'special_prices.xbox_signin_price',
            'games.xbox_signin_price',
            'special_prices.xbox_home_price',
            'games.xbox_home_price',
            'games.xbox_signin_status',
            'games.xbox_home_status'
        );

        $query->havingRaw(
            request()->boolean('in_stock_only')
                ? '(games.xbox_signin_status = 1 AND SUM(xbox_accounts.signin_stock) > 0)'
                    .' OR (games.xbox_home_status = 1 AND SUM(xbox_accounts.home_stock) > 0)'
                    .' OR SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END) > 0'
                : 'SUM(xbox_accounts.signin_stock) > 0 OR SUM(xbox_accounts.home_stock) > 0'
                    .' OR SUM(CASE WHEN ('.XboxAccount::fullSellEligibleSql().') THEN 1 ELSE 0 END) > 0'
        );

        $query->orderByRaw('games.display_order IS NULL')
            ->orderBy('games.display_order')
            ->orderByDesc('games.id');

        if ($limit !== null) {
            $rows = $query->limit($limit)->get();
            $gameIds = $rows->pluck('id')->toArray();
        } else {
            $paginator = $query->paginate(20)->withQueryString();
            $gameIds = $paginator->pluck('id')->toArray();
        }

        $ratingByGameId = [];
        if (! empty($gameIds)) {
            $ratingByGameId = DB::table('reviews')
                ->selectRaw('reviewable_id, AVG(stars) as average, COUNT(*) as count')
                ->where('reviewable_type', (new Game())->getMorphClass())
                ->where('status', \App\Models\Review::STATUS_APPROVED)
                ->whereIn('reviewable_id', $gameIds)
                ->groupBy('reviewable_id')
                ->get()
                ->keyBy('reviewable_id');
        }

        $posOffersByGameId = GamePosProduct::shopOffersFor(array_map('intval', $gameIds));

        $mapGame = function ($game) use ($ratingByGameId, $posOffersByGameId) {
            $types = [
                'signin' => $this->calculateXboxTypeAvailability($game, 'signin'),
                'home' => $this->calculateXboxTypeAvailability($game, 'home'),
                'full' => $this->calculateXboxTypeAvailability($game, 'full'),
            ];
            $rating = $ratingByGameId[$game->id] ?? null;
            $excerpt = trim((string) ($game->excerpt ?? ''));

            return [
                'id' => $game->id,
                'title' => $game->title,
                'code' => $game->code,
                'product_type' => $game->product_type,
                'console_family' => Game::CONSOLE_XBOX,
                'excerpt' => $excerpt !== '' ? $excerpt : null,
                'image_url' => $game->image_url,
                'types' => $types,
                'pos_offers' => (object) array_intersect_key(
                    $posOffersByGameId[(int) $game->id] ?? [],
                    ['xbox' => true]
                ),
                'rating_average' => $rating ? round((float) $rating->average, 1) : 0,
                'rating_count' => $rating ? (int) $rating->count : 0,
            ];
        };

        if ($limit !== null) {
            return $rows->map($mapGame)->values()->all();
        }

        $paginator->setCollection($paginator->getCollection()->map($mapGame));

        return response()->json($paginator);
    }

    /**
     * @param  object  $game
     * @return array{available:bool,stock:int,price:float,status:string,reason:?string}
     */
    private function calculateXboxTypeAvailability(object $game, string $type): array
    {
        if ($type === 'full') {
            $stock = (int) ($game->total_full_stock ?? 0);
            $available = $stock > 0;

            return [
                'available' => $available,
                'stock' => $stock,
                'price' => (float) ($game->full_price ?? 0),
                'status' => $available ? 'enabled' : 'disabled',
                'reason' => $available ? null : 'No full accounts available.',
            ];
        }

        $stock = (int) ($game->{'total_'.$type.'_stock'} ?? 0);
        $status = (bool) ($game->{$type.'_status'} ?? false);
        $price = (float) ($game->{$type.'_price'} ?? 0);
        $available = $stock > 0 && $status;
        $reason = null;
        if (! $status) {
            $reason = 'This type is currently disabled for this game.';
        } elseif ($stock === 0) {
            $reason = 'Out of stock.';
        }

        return [
            'available' => $available,
            'stock' => $stock,
            'price' => $price,
            'status' => $status ? 'enabled' : 'disabled',
            'reason' => $reason,
        ];
    }

    /**
     * HAVING clause matching calculateTypeAvailability(): at least one of primary,
     * secondary or full is enabled and has stock (offline is not sold in the shop).
     */
    private function sellableOffersHavingSql(int $platform): string
    {
        $primaryStockSql = 4 === $platform
            ? 'SUM(CASE WHEN accounts.ps4_offline_stock = 0 AND accounts.ps4_primary_stock > 0 THEN 1 ELSE 0 END) > 0'
            : "SUM(accounts.ps{$platform}_primary_stock) > 0";

        return "(games.ps{$platform}_primary_status = 1 AND {$primaryStockSql})"
            . " OR (games.ps{$platform}_secondary_status = 1 AND SUM(accounts.ps{$platform}_secondary_stock) > 0)"
            . ' OR SUM(CASE WHEN (' . Account::fullSellEligibleSql() . ') THEN 1 ELSE 0 END) > 0';
    }

    /**
     * Calculate availability for a specific game type.
     *
     * @param int    $game_id
     * @param int    $platform
     * @param string $type
     * @param object $game
     * @param array  $ps4PrimaryAvailableGames Pre-fetched game IDs with PS4 primary availability
     * @return array
     */
    private function calculateTypeAvailability($game_id, $platform, $type, $game, $ps4PrimaryAvailableGames = array())
    {
        if ($type === 'full') {
            $total_stock = (int) ($game->total_full_stock ?? 0);
            $price = (float) ($game->full_price ?? 0);
            $available = $total_stock > 0;

            return array(
                'available' => $available,
                'stock'     => $total_stock,
                'price'     => $price,
                'status'    => $available ? 'enabled' : 'disabled',
                'reason'    => $available ? null : 'No full accounts available.',
            );
        }

        $stock_field  = "total_{$type}_stock";
        $status_field = "{$type}_status";
        $price_field  = "{$type}_price";

        $total_stock = $game->$stock_field;
        $status      = $game->$status_field;
        $price       = $game->$price_field;

        // Base availability check: must have stock and status enabled
        $available = ( $total_stock > 0 && $status );
        $reason    = null;

        if ( ! $status ) {
            $reason = 'This type is currently disabled for this game.';
        } elseif ( $total_stock == 0 ) {
            $reason = 'Out of stock.';
        } elseif ( $platform == 4 && $type === 'primary' ) {
            // PS4 Primary special rule: must have at least one account with offline = 0 AND primary > 0
            // Use pre-fetched data to avoid N+1 query
            $available_account = in_array( $game_id, $ps4PrimaryAvailableGames );

            // Fallback: if the aggregated offline stock is already zero, trust the query result
            if ( ! $available_account && isset( $game->total_offline_stock ) && (int) $game->total_offline_stock === 0 ) {
                $available_account = true;
            }

            if ( ! $available_account ) {
                $available = false;
                $reason    = 'PS4 primary accounts require offline stock to be 0. All available primary accounts currently have offline stock.';
            }
        }

        return array(
            'available' => $available,
            'stock'     => (int) $total_stock,
            'price'     => (float) $price,
            'status'    => $status ? 'enabled' : 'disabled',
            'reason'    => $reason,
        );
    }



    /**
     * Show the list of PS4 games.
     *
     * @return \Illuminate\View\View
     */
    public function showPS4Games()
    {
        return $this->getGamesByPlatform(4, Game::TYPE_GAME);
    }

    public function showPS4Subscriptions()
    {
        return $this->getGamesByPlatform(4, Game::TYPE_SUBSCRIPTION);
    }

    /**
     * Show WooCommerce eligible PS4 games (offline stock = 0 with available primary stock).
     *
     * @return \Illuminate\View\View
     */
    public function showWooCommerceEligiblePS4Games()
    {
        $page = request()->input('page', 1);

        $user = Auth::user();
        $storeProfileId = $user->store_profile_id;

        $cacheKey = CacheManager::getGameListingKey('ps4_wc', $page, $storeProfileId);

        $psGames = CacheManager::getGameListing('ps4_wc', $page, function () use ($storeProfileId) {
            return $this->fetchWooCommerceEligiblePS4Games($storeProfileId);
        }, $storeProfileId);

        $this->isPrimaryActive($psGames, 'ps4_primary_stock', 'ps4_offline_stock', 4);

        $storeProfiles = StoresProfile::all();
        $cacheMetadata = CacheManager::getCacheMetadata($cacheKey);
        $fromCache = CacheManager::wasCacheHit($cacheKey);

        $n = 4;
        $pageTitle = 'Manager - WooCommerce Eligible PS4 Games';
        $pageHeading = 'WooCommerce eligible PS4';
        $pageDescription = 'Games with primary accounts that can sync to WooCommerce (offline stock is zero).';
        $showSearch = false;
        $searchRoute = route('manager.games.search.ps4');
        $productType = Game::TYPE_GAME;

        return view('manager.games_listings', compact(
            'psGames',
            'n',
            'storeProfiles',
            'cacheKey',
            'cacheMetadata',
            'fromCache',
            'pageTitle',
            'pageHeading',
            'pageDescription',
            'showSearch',
            'searchRoute',
            'productType'
        ));
    }


    public function showPS5Games()
    {
        return $this->getGamesByPlatform(5, Game::TYPE_GAME);
    }

    public function showPS5Subscriptions()
    {
        return $this->getGamesByPlatform(5, Game::TYPE_SUBSCRIPTION);
    }

    public function getGamesWithAccountStocks()
    {
        $psGames = DB::table('accounts')
                    ->select(
                        'games.*',
                        'accounts.game_id',
                        DB::raw('SUM(accounts.ps4_offline_stock) as ps4_offline_stock'),
                        DB::raw('SUM(accounts.ps4_primary_stock) as ps4_primary_stock'),
                        DB::raw('SUM(accounts.ps4_secondary_stock) as ps4_secondary_stock'),
                        DB::raw('SUM(accounts.ps5_offline_stock) as ps5_offline_stock'),
                        DB::raw('SUM(accounts.ps5_primary_stock) as ps5_primary_stock'),
                        DB::raw('SUM(accounts.ps5_secondary_stock) as ps5_secondary_stock')
                    )
                    ->join('games', 'accounts.game_id', '=', 'games.id')
                    ->groupBy('accounts.game_id')
                    ->paginate(10); // Paginate 10 results per page

        $storeProfiles = StoresProfile::all(); // Fetch all store profiles
        return view('manager.games_listings', compact('psGames', 'storeProfiles'));
    }
    public function searchPS4Games(Request $request)
    {
        return $this->searchPlatformListings($request, 4, Game::TYPE_GAME);
    }

    public function searchPS4Subscriptions(Request $request)
    {
        return $this->searchPlatformListings($request, 4, Game::TYPE_SUBSCRIPTION);
    }

    public function searchPS5Games(Request $request)
    {
        return $this->searchPlatformListings($request, 5, Game::TYPE_GAME);
    }

    public function searchPS5Subscriptions(Request $request)
    {
        return $this->searchPlatformListings($request, 5, Game::TYPE_SUBSCRIPTION);
    }

    private function searchPlatformListings(Request $request, int $n, string $productType)
    {
        $query = $request->input('query', '');
        $psGames = $this->filterGames($n, $query, $productType);
        $offline_stock   = "ps{$n}_offline_stock";
        $primary_stock   = "ps{$n}_primary_stock";
        $this->isPrimaryActive($psGames, $primary_stock, $offline_stock, $n);

        return view('manager.partials.games_list', compact('psGames', 'n'))->render();
    }

    public function searchGamesByTitle(Request $request)
    {
        $query = $request->input('query', '');
        $productType = Game::normalizeProductType($request->input('product_type', Game::TYPE_GAME));

        $games = Game::ofProductType($productType)
            ->where('title', 'LIKE', "%{$query}%")
            ->paginate(10);

        return view('manager.partials.games_row', compact('games'))->render();
    }

    public function searchSubscriptionsByTitle(Request $request)
    {
        $request->merge(['product_type' => Game::TYPE_SUBSCRIPTION]);

        return $this->searchGamesByTitle($request);
    }


    private function filterGames($platform, $query, string $productType = Game::TYPE_GAME)
    {
        $productType = Game::normalizeProductType($productType);
        $user = Auth::user();
        $storeProfileId = $user->store_profile_id;

        $image_url = "ps{$platform}_image_url";

        $offline_stock   = "ps{$platform}_offline_stock";
        $primary_stock   = "ps{$platform}_primary_stock";
        $secondary_stock = "ps{$platform}_secondary_stock";

        $offline_status   = "ps{$platform}_offline_status";
        $primary_status   = "ps{$platform}_primary_status";
        $secondary_status = "ps{$platform}_secondary_status";

        $offline_price   = "ps{$platform}_offline_price";
        $primary_price   = "ps{$platform}_primary_price";
        $secondary_price = "ps{$platform}_secondary_price";
        // Fetch games and their special prices if the user has a store profile
        $psGames = DB::table('accounts')
            ->select(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                "games.{$image_url}",
                "games.{$offline_status}",
                "games.{$primary_status}",
                "games.{$secondary_status}",
                DB::raw("COALESCE(special_prices.ps{$platform}_primary_price, games.ps{$platform}_primary_price) as ps{$platform}_primary_price"),
                DB::raw("COALESCE(special_prices.ps{$platform}_secondary_price, games.ps{$platform}_secondary_price) as ps{$platform}_secondary_price"),
                DB::raw("COALESCE(special_prices.ps{$platform}_offline_price, games.ps{$platform}_offline_price) as ps{$platform}_offline_price"),
                DB::raw("SUM(accounts.{$offline_stock}) as {$offline_stock}"),
                DB::raw("SUM(accounts.{$primary_stock}) as {$primary_stock}"),
                DB::raw("SUM(accounts.{$secondary_stock}) as {$secondary_stock}"),
                DB::raw("SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) as ps{$platform}_full_stock")
            )
            ->join('games', 'accounts.game_id', '=', 'games.id')
            ->leftJoin('special_prices', function ($join) use ($storeProfileId) {
                $join->on('games.id', '=', 'special_prices.game_id')
                    ->where('special_prices.store_profile_id', '=', $storeProfileId);
            })
            ->where('games.product_type', $productType)
            ->where(function ($queryBuilder) use ($query) {
                // Apply search filter
                $queryBuilder->where('games.title', 'LIKE', "%{$query}%")
                             ->orWhere('games.code', 'LIKE', "%{$query}%");
            })
            ->groupBy(
                'games.id',
                'games.title',
                'games.code',
                'games.product_type',
                'games.full_price',
                "games.{$image_url}",
                "games.{$offline_status}",
                "games.{$primary_status}",
                "games.{$secondary_status}",
                "games.{$offline_price}",
                "games.{$primary_price}",
                "games.{$secondary_price}",
                "special_prices.ps{$platform}_primary_price",
                "special_prices.ps{$platform}_secondary_price",
                "special_prices.ps{$platform}_offline_price",
            )
            ->havingRaw("SUM(accounts.{$offline_stock}) > 0 OR SUM(accounts.{$primary_stock}) > 0 OR SUM(accounts.{$secondary_stock}) > 0 OR SUM(CASE WHEN (" . Account::fullSellEligibleSql() . ") THEN 1 ELSE 0 END) > 0")
            ->paginate(10);  // Paginate 10 results per page

        // Optimize: Determine if the primary stock is active using single query
        $this->isPrimaryActive($psGames, $primary_stock, $offline_stock, $platform);

        return $psGames;
    }

    /**
     * Show the system health check page for managers
     *
     * @return \Illuminate\View\View
     */
    public function healthCheck()
    {
        $healthData = [];
        
        // PHP Information
        $healthData['php'] = [
            'version' => PHP_VERSION,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'post_max_size' => ini_get('post_max_size'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
        ];

        // Laravel Configuration
        $healthData['laravel'] = [
            'version' => app()->version(),
            'environment' => app()->environment(),
            'debug_mode' => config('app.debug'),
            'timezone' => config('app.timezone'),
            'locale' => config('app.locale'),
        ];

        // Cache Configuration
        $healthData['cache'] = [
            'default_driver' => config('cache.default'),
            'stores' => array_keys(config('cache.stores')),
        ];

        // Session Configuration
        $healthData['session'] = [
            'driver' => config('session.driver'),
            'lifetime' => config('session.lifetime'),
            'secure' => config('session.secure'),
            'same_site' => config('session.same_site'),
        ];

        // Queue Configuration
        $healthData['queue'] = [
            'default' => config('queue.default'),
            'connections' => array_keys(config('queue.connections')),
        ];

        // Database Check
        $healthData['database'] = [
            'default' => config('database.default'),
            'connection' => 'not_checked',
        ];
        
        try {
            DB::connection()->getPdo();
            $healthData['database']['connection'] = 'working';
            $healthData['database']['driver'] = DB::connection()->getDriverName();
            $healthData['database']['database'] = DB::connection()->getDatabaseName();
        } catch (\Exception $e) {
            $healthData['database']['connection'] = 'error';
            $healthData['database']['message'] = $e->getMessage();
        }

        // Redis Check
        $healthData['redis'] = [
            'configured' => in_array(config('cache.default'), ['redis']) || in_array(config('session.driver'), ['redis']),
            'extension_loaded' => extension_loaded('redis'),
            'status' => 'not_checked',
        ];

        if ($healthData['redis']['extension_loaded']) {
            try {
                $redis = \Illuminate\Support\Facades\Redis::connection();
                $redis->ping();
                $healthData['redis']['status'] = 'working';
                $healthData['redis']['host'] = config('database.redis.default.host');
                $healthData['redis']['port'] = config('database.redis.default.port');
            } catch (\Exception $e) {
                $healthData['redis']['status'] = 'error';
                $healthData['redis']['message'] = $e->getMessage();
            }
        } else {
            $healthData['redis']['status'] = 'not_available';
            $healthData['redis']['message'] = 'PHP Redis extension not loaded';
        }

        // File Cache Statistics (if using file driver)
        if (config('cache.default') === 'file') {
            $healthData['file_cache'] = [
                'configured' => true,
                'status' => 'working',
                'path' => config('cache.stores.file.path'),
            ];
            
            try {
                $cachePath = config('cache.stores.file.path');
                
                // Count cache files
                $files = glob($cachePath . '/*');
                $fileCount = is_array($files) ? count($files) : 0;
                
                // Calculate total size
                $totalSize = 0;
                if (is_array($files)) {
                    foreach ($files as $file) {
                        if (is_file($file)) {
                            $totalSize += filesize($file);
                        }
                    }
                }
                
                $healthData['file_cache']['statistics'] = [
                    'total_files' => $fileCount,
                    'total_size' => $totalSize,
                    'total_size_formatted' => $this->formatBytes($totalSize),
                    'writable' => is_writable($cachePath),
                ];
            } catch (\Exception $e) {
                $healthData['file_cache']['error'] = $e->getMessage();
            }
        }
        
        // Memcached Check (only if configured as cache driver or session driver)
        $memcachedConfigured = in_array(config('cache.default'), ['memcached']) 
                            || in_array(config('session.driver'), ['memcached']);
        
        $healthData['memcached'] = [
            'configured' => $memcachedConfigured,
            'extension_loaded' => extension_loaded('memcached'),
            'status' => 'not_checked',
            'host' => config('cache.stores.memcached.servers.0.host', '127.0.0.1'),
            'port' => config('cache.stores.memcached.servers.0.port', 11211),
        ];
        
        // Only check Memcached if it's actually being used
        if (!$memcachedConfigured) {
            $healthData['memcached']['status'] = 'not_configured';
            $healthData['memcached']['message'] = 'Memcached is not configured as cache or session driver';
        }

        if ($memcachedConfigured && $healthData['memcached']['extension_loaded']) {
            try {
                $memcached = new \Memcached();
                $memcached->setOption(\Memcached::OPT_CONNECT_TIMEOUT, 2000);
                $memcached->setOption(\Memcached::OPT_SEND_TIMEOUT, 2000);
                $memcached->setOption(\Memcached::OPT_RECV_TIMEOUT, 2000);
                $memcached->setOption(\Memcached::OPT_RETRY_TIMEOUT, 1);
                
                $memcached->addServer(
                    config('cache.stores.memcached.servers.0.host', '127.0.0.1'),
                    config('cache.stores.memcached.servers.0.port', 11211)
                );
                
                // Get server stats to check if server is reachable
                $stats = $memcached->getStats();
                $serverKey = $healthData['memcached']['host'] . ':' . $healthData['memcached']['port'];
                
                if (empty($stats) || !isset($stats[$serverKey])) {
                    $healthData['memcached']['status'] = 'error';
                    $healthData['memcached']['message'] = 'Cannot connect to Memcached server. Please check if Memcached service is running.';
                    $healthData['memcached']['solution'] = 'Start Memcached service or check host/port configuration.';
                } else {
                    $serverStats = $stats[$serverKey];
                    
                    // Try to set and get a value
                    $testKey = 'health_check_' . time();
                    $setResult = $memcached->set($testKey, 'test', 5);
                    
                    if (!$setResult) {
                        $resultCode = $memcached->getResultCode();
                        $healthData['memcached']['status'] = 'error';
                        $healthData['memcached']['message'] = 'Failed to write to Memcached. Result code: ' . $resultCode;
                        $healthData['memcached']['result_message'] = $memcached->getResultMessage();
                    } else {
                        $getValue = $memcached->get($testKey);
                        $memcached->delete($testKey);
                        
                        if ($getValue === 'test') {
                            $healthData['memcached']['status'] = 'working';
                            
                            // Add memory and performance statistics
                            $healthData['memcached']['memory'] = [
                                'used_bytes' => $serverStats['bytes'],
                                'used_formatted' => $this->formatBytes($serverStats['bytes']),
                                'max_bytes' => $serverStats['limit_maxbytes'],
                                'max_formatted' => $this->formatBytes($serverStats['limit_maxbytes']),
                                'usage_percent' => round(($serverStats['bytes'] / $serverStats['limit_maxbytes']) * 100, 2),
                                'free_bytes' => $serverStats['limit_maxbytes'] - $serverStats['bytes'],
                                'free_formatted' => $this->formatBytes($serverStats['limit_maxbytes'] - $serverStats['bytes']),
                            ];
                            
                            $totalOps = $serverStats['get_hits'] + $serverStats['get_misses'];
                            $healthData['memcached']['performance'] = [
                                'curr_items' => $serverStats['curr_items'],
                                'total_items' => $serverStats['total_items'],
                                'evictions' => $serverStats['evictions'],
                                'get_hits' => $serverStats['get_hits'],
                                'get_misses' => $serverStats['get_misses'],
                                'hit_rate' => $totalOps > 0 
                                    ? round(($serverStats['get_hits'] / $totalOps) * 100, 2) 
                                    : 0,
                            ];
                        } else {
                            $healthData['memcached']['status'] = 'error';
                            $healthData['memcached']['message'] = 'Memcached not responding correctly (read test failed)';
                            $healthData['memcached']['result_code'] = $memcached->getResultCode();
                            $healthData['memcached']['result_message'] = $memcached->getResultMessage();
                        }
                    }
                }
            } catch (\Exception $e) {
                $healthData['memcached']['status'] = 'error';
                $healthData['memcached']['message'] = $e->getMessage();
                $healthData['memcached']['exception'] = get_class($e);
            }
        } else {
            $healthData['memcached']['status'] = 'not_available';
            $healthData['memcached']['message'] = 'PHP Memcached extension not loaded';
        }

        // Storage Check
        $healthData['storage'] = [
            'disk' => config('filesystems.default'),
            'writable' => is_writable(storage_path()),
            'free_space' => $this->formatBytes(disk_free_space(storage_path())),
            'total_space' => $this->formatBytes(disk_total_space(storage_path())),
        ];

        // PHP Extensions Check
        $requiredExtensions = ['pdo', 'mbstring', 'openssl', 'json', 'tokenizer', 'xml', 'ctype', 'fileinfo'];
        $optionalExtensions = ['redis', 'memcached', 'imagick', 'gd', 'zip', 'curl'];
        
        $healthData['extensions'] = [
            'required' => [],
            'optional' => [],
        ];

        foreach ($requiredExtensions as $ext) {
            $healthData['extensions']['required'][$ext] = extension_loaded($ext);
        }

        foreach ($optionalExtensions as $ext) {
            $healthData['extensions']['optional'][$ext] = extension_loaded($ext);
        }

        // Cache Test
        try {
            $testKey = 'health_check_cache_' . time();
            Cache::put($testKey, 'test_value', 60);
            $testValue = Cache::get($testKey);
            Cache::forget($testKey);
            
            $healthData['cache']['test'] = ($testValue === 'test_value') ? 'working' : 'error';
        } catch (\Exception $e) {
            $healthData['cache']['test'] = 'error';
            $healthData['cache']['test_message'] = $e->getMessage();
        }

        // Get Cache Statistics from CacheManager
        try {
            $cacheStats = CacheManager::getStats();
            $healthData['cache']['stats'] = $cacheStats;
        } catch (\Exception $e) {
            $healthData['cache']['stats'] = ['error' => $e->getMessage()];
        }

        return view('manager.health-check', compact('healthData'));
    }

    /**
     * Helper function to format bytes to human-readable format
     *
     * @param int $bytes
     * @return string
     */
    private function formatBytes($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, 2) . ' ' . $units[$i];
    }
}
