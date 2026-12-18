<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\StoresProfile;
use App\Models\User;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Sales sell-log search is limited to that seller's own orders from the last 24 hours.
 */
class SellLogSalesSearchScopeTest extends TestCase
{
    use DatabaseTransactions;

    private StoresProfile $store;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->store = StoresProfile::factory()->create();
        $this->tag = uniqid('sales-scope-');
    }

    public function test_sales_search_returns_only_own_orders_from_the_last_24_hours(): void
    {
        $sales = $this->userWithRole('sales');
        $other = $this->userWithRole('sales');

        $ownRecent = $this->makeOrder($sales, 'Own Recent '.$this->tag);
        $ownOld = $this->makeOrder($sales, 'Own Old '.$this->tag, now()->subHours(25));
        $otherRecent = $this->makeOrder($other, 'Other Recent '.$this->tag);

        $rows = $this->actingAs($sales, 'admin')
            ->getJson(route('manager.orders.search', ['search' => $this->tag]))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('orderRow-'.$ownRecent->id, $rows);
        $this->assertStringNotContainsString('orderRow-'.$ownOld->id, $rows);
        $this->assertStringNotContainsString('orderRow-'.$otherRecent->id, $rows);
    }

    public function test_sales_cannot_widen_search_with_a_client_date_range(): void
    {
        $sales = $this->userWithRole('sales');
        $ownOld = $this->makeOrder($sales, 'Dated Own '.$this->tag, now()->subDays(3));

        $rows = $this->actingAs($sales, 'admin')
            ->getJson(route('manager.orders.search', [
                'search'     => $this->tag,
                'start_date' => now()->subDays(7)->toDateString(),
                'end_date'   => now()->toDateString(),
            ]))
            ->assertOk()
            ->json('rows');

        $this->assertStringNotContainsString('orderRow-'.$ownOld->id, $rows);
    }

    public function test_admin_search_still_returns_other_sellers_orders(): void
    {
        $admin = $this->userWithRole('admin');
        $sales = $this->userWithRole('sales');
        $order = $this->makeOrder($sales, 'Admin Sees '.$this->tag);

        $rows = $this->actingAs($admin, 'admin')
            ->getJson(route('manager.orders.search', ['search' => $this->tag]))
            ->assertOk()
            ->json('rows');

        $this->assertStringContainsString('orderRow-'.$order->id, $rows);
    }

    private function makeOrder(User $seller, string $buyerName, $createdAt = null): Order
    {
        $order = Order::create([
            'seller_id'        => $seller->id,
            'store_profile_id' => $this->store->id,
            'buyer_phone'      => '0107'.random_int(1000000, 9999999),
            'buyer_name'       => $buyerName,
            'price'            => 100,
            'sold_item'        => 'card',
        ]);

        if ($createdAt !== null) {
            $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        }

        return $order->fresh();
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $role->capabilities = app(RolePermissionService::class)->defaultMatrix()[$roleName] ?? [];
        $role->save();

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);

        return $user->fresh()->load('roles');
    }
}
