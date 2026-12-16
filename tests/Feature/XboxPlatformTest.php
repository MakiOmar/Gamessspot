<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GamePosProduct;
use App\Models\Role;
use App\Models\StoresProfile;
use App\Models\User;
use App\Models\XboxAccount;
use App\Services\PosCatalogSync;
use App\Services\PosSaleProductResolver;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class XboxPlatformTest extends TestCase
{
    use DatabaseTransactions;

    private StoresProfile $store;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Cache::put('api_token', 'test-token', 60);
        $this->store = StoresProfile::factory()->create();
        $this->seller = User::factory()->create(['is_active' => true]);
        $this->seller->roles()->attach(Role::firstOrCreate(['name' => 'admin'])->id);
        config(['services.xbox.enabled' => true]);
    }

    private function makeXboxGame(array $overrides = []): Game
    {
        return Game::factory()->xbox()->create($overrides);
    }

    private function makeXboxAccount(Game $game, array $overrides = []): XboxAccount
    {
        return XboxAccount::factory()->create(array_merge([
            'game_id' => $game->id,
            'is_full' => true,
            'signin_stock' => 1,
            'home_stock' => 1,
        ], $overrides));
    }

    private function createAdminEditor(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin']);
        $matrix = app(RolePermissionService::class)->defaultMatrix();
        if (isset($matrix['admin'])) {
            $role->capabilities = $matrix['admin'];
            $role->save();
        }

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);

        return $user->fresh()->load('roles');
    }

    /**
     * Mimic the manager games modal: every price field is posted, blank ones as ''.
     */
    private function managerGameStorePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Manager Store Game '.uniqid(),
            'code' => 'MS-'.uniqid(),
            'product_type' => Game::TYPE_GAME,
            'console_family' => Game::CONSOLE_PLAYSTATION,
            'full_price' => 100,
            'xbox_signin_price' => '',
            'xbox_home_price' => '',
            'ps4_primary_price' => '',
            'ps4_secondary_price' => '',
            'ps4_offline_price' => '',
            'ps5_primary_price' => '',
            'ps5_secondary_price' => '',
            'ps5_offline_price' => '',
            'xbox_signin_status' => 0,
            'xbox_home_status' => 0,
            'ps4_primary_status' => 1,
            'ps4_secondary_status' => 1,
            'ps4_offline_status' => 1,
            'ps5_primary_status' => 1,
            'ps5_secondary_status' => 1,
            'ps5_offline_status' => 1,
        ], $overrides);
    }

    public function test_pos_catalog_pushes_only_xbox_offers_for_xbox_games(): void
    {
        Http::fake(function (Request $request) {
            $items = [];
            foreach ($request['items'] as $i => $item) {
                $items[] = [
                    'sku' => $item['sku'],
                    'product_id' => 8000 + $i,
                    'variation_id' => 9000 + $i,
                    'active' => $item['active'],
                ];
            }

            return Http::response(['success' => true, 'items' => $items]);
        });

        $game = $this->makeXboxGame();
        app(PosCatalogSync::class)->pushGame($game);

        Http::assertSent(function (Request $request) use ($game) {
            $skus = array_column($request['items'], 'sku');

            return $skus === [
                "ACCOUNTS-GAME-{$game->id}-XBOX-SIGNIN",
                "ACCOUNTS-GAME-{$game->id}-XBOX-HOME",
                "ACCOUNTS-GAME-{$game->id}-XBOX-FULL",
            ];
        });

        $this->assertSame(3, GamePosProduct::where('game_id', $game->id)->where('platform', 'xbox')->count());
    }

    public function test_parse_sold_item_for_xbox(): void
    {
        $this->assertSame(['xbox', 'signin'], PosSaleProductResolver::parseSoldItem('xbox_signin_stock'));
        $this->assertSame(['xbox', 'home'], PosSaleProductResolver::parseSoldItem('xbox_home_stock'));
        $this->assertSame(['xbox', 'full'], PosSaleProductResolver::parseSoldItem('xbox_full'));
    }

    public function test_check_stock_and_store_api_for_xbox_signin(): void
    {
        $game = $this->makeXboxGame();
        $account = $this->makeXboxAccount($game);

        Sanctum::actingAs(
            User::factory()->create(['is_active' => true]),
            ['orders:receive', 'orders:check-stock']
        );

        $this->postJson('/api/orders/check_stock', [
            'game_id' => $game->id,
            'platform' => 'xbox',
            'type' => 'signin',
        ])->assertOk()->assertJson(['is_available' => true]);

        $this->postJson('/api/orders/receive', [
            'store_profile_id' => $this->store->id,
            'game_id' => $game->id,
            'buyer_phone' => '0108'.random_int(1000000, 9999999),
            'buyer_name' => 'Xbox Buyer',
            'buyer_email' => 'xboxbuyer@example.com',
            'price' => 200,
            'type' => 'signin',
            'platform' => 'xbox',
            'wc_order_id' => 12345,
        ])->assertCreated()->assertJsonPath('account_details.email', $account->mail);

        $this->assertSame(0, (int) $account->fresh()->signin_stock);
        $this->assertFalse((bool) $account->fresh()->is_full);
        $this->assertDatabaseHas('orders', [
            'xbox_account_id' => $account->id,
            'sold_item' => 'xbox_signin_stock',
        ]);
    }

    public function test_full_sale_and_undo_restore_xbox_stocks(): void
    {
        $game = $this->makeXboxGame();
        $account = $this->makeXboxAccount($game);

        $sale = $this->actingAs($this->seller, 'admin')->postJson(route('orders.store'), [
            'store_profile_id' => $this->store->id,
            'game_id' => $game->id,
            'buyer_phone' => '0109'.random_int(1000000, 9999999),
            'buyer_name' => 'Full Buyer',
            'price' => 400,
            'type' => 'full',
            'platform' => 'xbox',
        ]);

        $sale->assertOk();
        $orderId = $sale->json('order_id');
        $account->refresh();
        $this->assertSame(0, (int) $account->signin_stock);
        $this->assertSame(0, (int) $account->home_stock);
        $this->assertFalse((bool) $account->is_full);

        $this->actingAs($this->seller, 'admin')
            ->postJson(route('manager.orders.undo'), ['order_id' => $orderId, 'sold_item' => 'xbox_full'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $account->refresh();
        $this->assertSame(1, (int) $account->signin_stock);
        $this->assertSame(1, (int) $account->home_stock);
        $this->assertTrue((bool) $account->is_full);
    }

    public function test_platform_api_lists_xbox_games(): void
    {
        $xbox = $this->makeXboxGame(['title' => 'Xbox Unique Title '.uniqid()]);
        $this->makeXboxAccount($xbox);

        $response = $this->getJson('/api/games/platform/xbox');
        $response->assertOk();

        $payload = $response->json('data') ?? $response->json();
        $titles = collect($payload)->pluck('title');
        $this->assertTrue($titles->contains($xbox->title));

        $first = collect($payload)->firstWhere('id', $xbox->id);
        $this->assertNotNull($first);
        $this->assertArrayHasKey('signin', $first['types']);
        $this->assertArrayHasKey('home', $first['types']);
        $this->assertArrayHasKey('full', $first['types']);
    }

    public function test_xbox_is_hidden_when_disabled(): void
    {
        config(['services.xbox.enabled' => false]);

        $game = $this->makeXboxGame();
        $this->makeXboxAccount($game);

        $this->getJson('/api/games/platform/xbox')->assertNotFound();
        $this->getJson('/api/games/featured/xbox')->assertNotFound();
        $this->getJson('/api/games/'.$game->id)->assertNotFound();

        Sanctum::actingAs(
            User::factory()->create(['is_active' => true]),
            ['orders:check-stock', 'orders:receive']
        );

        $this->postJson('/api/orders/check_stock', [
            'game_id' => $game->id,
            'platform' => 'xbox',
            'type' => 'signin',
        ])->assertNotFound()->assertJson(['is_available' => false]);

        $this->actingAs($this->seller, 'admin')
            ->get(route('manager.games.xbox'))
            ->assertNotFound();
    }

    public function test_manager_create_xbox_game_stores_blank_playstation_prices_as_zero(): void
    {
        $payload = $this->managerGameStorePayload([
            'console_family' => Game::CONSOLE_XBOX,
            'xbox_signin_price' => 150,
            'xbox_home_price' => 200,
            'xbox_signin_status' => 1,
            'xbox_home_status' => 1,
            'ps4_primary_status' => 0,
            'ps4_secondary_status' => 0,
            'ps4_offline_status' => 0,
            'ps5_primary_status' => 0,
            'ps5_secondary_status' => 0,
            'ps5_offline_status' => 0,
        ]);

        $this->actingAs($this->createAdminEditor(), 'admin')
            ->postJson(route('games.store'), $payload)
            ->assertOk()
            ->assertJson(['message' => 'Game created successfully!']);

        $game = Game::where('code', $payload['code'])->firstOrFail();
        $this->assertTrue($game->isXbox());
        $this->assertEquals(150, (float) $game->xbox_signin_price);
        $this->assertEquals(200, (float) $game->xbox_home_price);
        $this->assertEquals(0, (float) $game->ps4_primary_price);
        $this->assertEquals(0, (float) $game->ps4_secondary_price);
        $this->assertEquals(0, (float) $game->ps4_offline_price);
        $this->assertEquals(0, (float) $game->ps5_primary_price);
        $this->assertEquals(0, (float) $game->ps5_secondary_price);
        $this->assertEquals(0, (float) $game->ps5_offline_price);
    }

    public function test_manager_create_playstation_game_stores_blank_xbox_prices_as_zero(): void
    {
        $payload = $this->managerGameStorePayload([
            'console_family' => Game::CONSOLE_PLAYSTATION,
            'ps4_primary_price' => 50,
            'ps4_secondary_price' => 40,
            'ps4_offline_price' => 30,
            'ps5_primary_price' => 60,
            'ps5_secondary_price' => 45,
            'ps5_offline_price' => 35,
        ]);

        $this->actingAs($this->createAdminEditor(), 'admin')
            ->postJson(route('games.store'), $payload)
            ->assertOk()
            ->assertJson(['message' => 'Game created successfully!']);

        $game = Game::where('code', $payload['code'])->firstOrFail();
        $this->assertTrue($game->isPlayStation());
        $this->assertEquals(0, (float) $game->xbox_signin_price);
        $this->assertEquals(0, (float) $game->xbox_home_price);
        $this->assertEquals(50, (float) $game->ps4_primary_price);
        $this->assertEquals(60, (float) $game->ps5_primary_price);
    }

    public function test_manager_create_xbox_game_blocked_when_xbox_disabled(): void
    {
        config(['services.xbox.enabled' => false]);

        $payload = $this->managerGameStorePayload([
            'console_family' => Game::CONSOLE_XBOX,
            'xbox_signin_price' => 150,
            'xbox_home_price' => 200,
        ]);

        $this->actingAs($this->createAdminEditor(), 'admin')
            ->postJson(route('games.store'), $payload)
            ->assertStatus(422)
            ->assertJson(['message' => 'Xbox is not available.']);

        $this->assertDatabaseMissing('games', ['code' => $payload['code']]);
    }
}
