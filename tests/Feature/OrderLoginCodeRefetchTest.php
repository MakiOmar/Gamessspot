<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Game;
use App\Models\Order;
use App\Models\Role;
use App\Models\StoresProfile;
use App\Models\User;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * POST manager/orders/login-code: an employee fetches up to 3 replacement login codes for an order.
 */
class OrderLoginCodeRefetchTest extends TestCase
{
    use DatabaseTransactions;

    private StoresProfile $store;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->tag = uniqid();
        $this->store = StoresProfile::factory()->create();
    }

    public function test_fetch_replaces_the_order_code_and_removes_it_from_the_account(): void
    {
        $order = $this->orderWithAccount('C1 C2 C3');

        $this->fetch($this->userWithRole('admin'), $order, 0)
            ->assertOk()
            ->assertJsonPath('login_code', 'C1')
            ->assertJsonPath('fetches', 1)
            ->assertJsonPath('remaining', 2);

        $this->assertSame('C2 C3', $order->account->fresh()->login_code);
        $this->assertSame('C1', $order->fresh()->login_code);
        $this->assertSame(1, (int) $order->fresh()->login_code_fetches);
    }

    public function test_fourth_fetch_is_refused_and_takes_no_code(): void
    {
        $order = $this->orderWithAccount('C1 C2 C3 C4 C5');
        $admin = $this->userWithRole('admin');

        foreach (array(0, 1, 2) as $fetches) {
            $this->fetch($admin, $order, $fetches)->assertOk();
        }

        $this->fetch($admin, $order, 3)->assertStatus(422);
        $this->fetch($admin, $order, 2)->assertStatus(422)->assertJsonPath('limit_reached', true);

        $this->assertSame('C4 C5', $order->account->fresh()->login_code);
        $this->assertSame(3, (int) $order->fresh()->login_code_fetches);
    }

    public function test_stale_count_from_a_double_submit_takes_no_second_code(): void
    {
        $order = $this->orderWithAccount('C1 C2 C3');
        $admin = $this->userWithRole('admin');

        $this->fetch($admin, $order, 0)->assertOk();
        $this->fetch($admin, $order, 0)
            ->assertStatus(409)
            ->assertJsonPath('fetches', 1);

        $this->assertSame('C2 C3', $order->account->fresh()->login_code);
        $this->assertSame(1, (int) $order->fresh()->login_code_fetches);
    }

    public function test_no_codes_left_on_the_account(): void
    {
        $order = $this->orderWithAccount('  ');

        $this->fetch($this->userWithRole('admin'), $order, 0)->assertStatus(422);

        $this->assertSame(0, (int) $order->fresh()->login_code_fetches);
    }

    public function test_offline_orders_are_refused(): void
    {
        $order = $this->orderWithAccount('C1 C2', 'ps5_offline_stock');

        $this->fetch($this->userWithRole('admin'), $order, 0)->assertStatus(422);

        $this->assertSame('C1 C2', $order->account->fresh()->login_code);
    }

    public function test_primary_orders_are_allowed(): void
    {
        $order = $this->orderWithAccount('C1 C2', 'ps4_primary_stock');

        $this->fetch($this->userWithRole('admin'), $order, 0)->assertOk();
    }

    public function test_full_orders_are_allowed(): void
    {
        $order = $this->orderWithAccount('C1 C2', 'ps4_full');

        $this->fetch($this->userWithRole('admin'), $order, 0)
            ->assertOk()
            ->assertJsonPath('login_code', 'C1');

        $this->assertSame('C2', $order->account->fresh()->login_code);
    }

    public function test_orders_without_an_account_are_refused(): void
    {
        $order = $this->orderWithAccount('C1');
        $order->update(['account_id' => null]);

        $this->fetch($this->userWithRole('admin'), $order, 0)->assertStatus(422);
    }

    public function test_account_manager_can_fetch_a_code(): void
    {
        $order = $this->orderWithAccount('C1 C2');

        $this->fetch($this->userWithRole('account manager'), $order, 0)
            ->assertOk()
            ->assertJsonPath('login_code', 'C1');
    }

    public function test_call_center_and_accountant_are_forbidden(): void
    {
        $order = $this->orderWithAccount('C1 C2');

        $this->fetch($this->userWithRole('call center'), $order, 0)->assertForbidden();
        $this->fetch($this->userWithRole('accountant'), $order, 0)->assertForbidden();

        $this->assertSame('C1 C2', $order->account->fresh()->login_code);
    }

    public function test_sell_log_shows_the_button_for_account_managers(): void
    {
        // Account managers only see their own sales (no search-customer-orders).
        $manager = $this->userWithRole('account manager');
        $this->orderWithAccount('C1', 'ps5_secondary_stock', 'Manager Buyer ' . $this->tag)
            ->forceFill(array('seller_id' => $manager->id))
            ->save();

        $rows = $this->actingAs($manager, 'admin')
            ->getJson(route('manager.orders.search', array('search' => 'Manager Buyer ' . $this->tag)))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('fetch-login-code', $rows);
    }

    public function test_sell_log_button_shows_the_count_and_is_disabled_at_the_limit(): void
    {
        $admin = $this->userWithRole('admin');
        $order = $this->orderWithAccount('C1', 'ps5_secondary_stock', 'Button Buyer ' . $this->tag);

        $rows = $this->actingAs($admin, 'admin')
            ->getJson(route('manager.orders.search', array('search' => 'Button Buyer ' . $this->tag)))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('fetch-login-code', $rows);
        $this->assertStringContainsString('data-fetches="0"', $rows);
        $this->assertStringNotContainsString('disabled', $rows);

        $order->update(array('login_code_fetches' => 3));

        $rows = $this->getJson(route('manager.orders.search', array('search' => 'Button Buyer ' . $this->tag)))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('data-fetches="3"', $rows);
        $this->assertStringContainsString('disabled', $rows);
    }

    public function test_sell_log_has_no_button_for_offline_orders(): void
    {
        $this->orderWithAccount('C1', 'ps5_offline_stock', 'Offline Buyer ' . $this->tag);

        $rows = $this->actingAs($this->userWithRole('admin'), 'admin')
            ->getJson(route('manager.orders.search', array('search' => 'Offline Buyer ' . $this->tag)))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('Offline Buyer', $rows);
        $this->assertStringNotContainsString('fetch-login-code', $rows);
    }

    public function test_undo_after_a_fetch_returns_only_the_current_code(): void
    {
        // The sale took C1 (now on the order); the account still holds C2 C3 C4.
        $order = $this->orderWithAccount('C2 C3 C4', 'ps5_secondary_stock', null, 'C1');
        $admin = $this->userWithRole('admin');

        $this->fetch($admin, $order, 0)->assertOk()->assertJsonPath('login_code', 'C2');
        $this->assertSame('C3 C4', $order->account->fresh()->login_code);

        $this->actingAs($admin, 'admin')
            ->postJson(route('manager.orders.undo'), array('order_id' => $order->id, 'sold_item' => $order->sold_item))
            ->assertOk();

        $this->assertSame('C2 C3 C4', $order->account->fresh()->login_code);
    }

    private function fetch(User $user, Order $order, int $expectedFetches)
    {
        return $this->actingAs($user, 'admin')->postJson(route('manager.orders.login-code.refetch'), array(
            'order_id'         => $order->id,
            'expected_fetches' => $expectedFetches,
        ));
    }

    private function orderWithAccount(string $codes, string $soldItem = 'ps5_secondary_stock', ?string $buyer = null, ?string $orderCode = null): Order
    {
        $account = Account::factory()->create(array(
            'game_id'             => Game::factory()->create()->id,
            'ps5_secondary_stock' => 1,
            'login_code'          => $codes,
        ));

        return Order::create(array(
            'store_profile_id' => $this->store->id,
            'account_id'       => $account->id,
            'buyer_phone'      => '0109' . random_int(1000000, 9999999),
            'buyer_name'       => $buyer ?? 'Buyer ' . $this->tag,
            'price'            => 500,
            'notes'            => '',
            'sold_item'        => $soldItem,
            'login_code'       => $orderCode,
        ));
    }

    private function userWithRole(string $roleName): User
    {
        $role               = Role::firstOrCreate(array('name' => $roleName));
        $role->capabilities = app(RolePermissionService::class)->defaultMatrix()[$roleName] ?? array();
        $role->save();

        $user = User::factory()->create();
        $user->roles()->sync(array($role->id));

        return $user->fresh()->load('roles');
    }
}
