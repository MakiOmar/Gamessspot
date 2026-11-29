<?php

namespace Tests\Feature;

use GamesSpot\NextLoad\Mail\NextLoadPinRevealMail;
use GamesSpot\NextLoad\Mail\NextLoadSecurityAlertMail;
use App\Models\Card;
use App\Models\CardCategory;
use GamesSpot\NextLoad\Models\NextLoadOrder;
use App\Models\Role;
use App\Models\StoresProfile;
use App\Models\User;
use GamesSpot\NextLoad\Services\NextLoadCatalog;
use GamesSpot\NextLoad\Services\NextLoadClient;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Rawilk\Settings\Facades\Settings;
use Tests\TestCase;

/**
 * Manager screens under /manager/next-load (manage-next-load).
 */
class NextLoadAdminTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE = 'https://nl.test/APIS/V1/';

    private User $admin;

    private array $createResponses = [];

    private array $fetchResponses = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        config([
            'services.nextload.enabled' => true,
            'services.nextload.base_url' => self::BASE,
            'services.nextload.email' => 'merchant@example.com',
            'services.nextload.password' => 'pass',
            'services.nextload.security_code' => '1234',
        ]);
        foreach (['nextload:token', NextLoadClient::PRODUCTS_CACHE_KEY, NextLoadCatalog::BALANCE_CACHE_KEY, 'nextload:outage'] as $key) {
            Cache::forget($key);
        }
        $this->admin = $this->userWithRole('admin');

        Http::fake(function ($request) {
            return match (substr($request->url(), strlen(self::BASE))) {
                'Token' => Http::response(['status' => 'Success', 'token' => 'tok']),
                'Balance' => Http::response(['status' => 'Success', 'data' => [['balance' => '250.000']]]),
                'ProductsList' => Http::response(['status' => 'Success', 'data' => [
                    ['product_id' => 266, 'product' => 'Test', 'price' => '0.000'],
                    ['product_id' => 352, 'product' => 'amazon KSA 50 SAR', 'price' => '13.380', 'in_stock' => false],
                ]]),
                'CreateOrder' => Http::response(array_shift($this->createResponses) ?? ['status' => 'Error', 'message' => 'none'], 200),
                'FetchOrder' => Http::response(array_shift($this->fetchResponses) ?? ['status' => 'Error', 'message' => 'none'], 200),
                default => Http::response(['status' => 'Error', 'message' => 'unknown'], 404),
            };
        });
    }

    public function test_pages_require_manage_next_load(): void
    {
        $this->actingAs($this->userWithRole('sales'), 'admin')
            ->get(route('manager.next-load.index'))
            ->assertForbidden();
    }

    public function test_admin_pages_render(): void
    {
        $category = $this->linkedCategory();
        $order = $this->completeOrder($category);
        $this->actingAs($this->admin, 'admin');

        $this->get(route('manager.next-load.index'))
            ->assertOk()
            ->assertSee('250.000')
            ->assertSee('Linked categories')
            ->assertSee('Refresh balance')
            ->assertSee($category->name);
        $this->get(route('manager.next-load.products'))->assertOk()->assertSee('amazon KSA 50 SAR')->assertSee('Out of stock')->assertSee('In stock');
        $this->get(route('manager.next-load.links.create', ['product_id' => 352]))->assertOk()->assertSee('Linking buys nothing by itself.');
        $this->get(route('manager.next-load.links.edit', $category))->assertOk()->assertSee($category->name);
        $this->get(route('manager.next-load.orders.index'))->assertOk()->assertSee($order->reference);
        $this->get(route('manager.next-load.orders.show', $order))->assertOk()->assertDontSee('PIN-ADMIN');
    }

    public function test_refresh_balance_re_reads_live_balance(): void
    {
        Cache::put(NextLoadCatalog::BALANCE_CACHE_KEY, '1.000', 900);
        config(['services.nextload.low_balance' => '300']);

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('manager.next-load.refresh-balance'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('balance', '250.000')
            ->assertJsonPath('low', true);

        $this->assertSame('250.000', Cache::get(NextLoadCatalog::BALANCE_CACHE_KEY));
    }

    public function test_link_existing_and_new_category(): void
    {
        $existing = CardCategory::create(['name' => 'Existing '.uniqid(), 'price' => 900]);
        $this->actingAs($this->admin, 'admin');

        $this->postJson(route('manager.next-load.links.store'), [
            'next_load_product_id' => 352,
            'supplier_mode' => 'local_first',
            'card_category_id' => $existing->id,
        ])->assertOk()->assertJsonPath('success', true);
        $existing->refresh();
        $this->assertSame(352, $existing->next_load_product_id);
        $this->assertSame('13.380', (string) $existing->supplier_cost);

        $name = 'From product '.uniqid();
        $this->postJson(route('manager.next-load.links.store'), [
            'next_load_product_id' => 266,
            'supplier_mode' => 'supplier_only',
            'name' => $name,
            'price' => 50,
        ])->assertOk();
        $this->assertDatabaseHas('card_categories', ['name' => $name, 'next_load_product_id' => 266, 'supplier_mode' => 'supplier_only']);

        $this->postJson(route('manager.next-load.links.store'), [
            'next_load_product_id' => 999,
            'supplier_mode' => 'supplier_only',
            'card_category_id' => $existing->id,
        ])->assertStatus(422);
    }

    public function test_update_and_unlink(): void
    {
        $category = $this->linkedCategory();
        $this->actingAs($this->admin, 'admin');

        $this->putJson(route('manager.next-load.links.update', $category), ['next_load_product_id' => 352, 'supplier_mode' => 'local_first', 'supplier_daily_limit' => '20'])
            ->assertOk();
        $category->refresh();
        $this->assertSame('local_first', $category->supplier_mode);
        $this->assertSame(20, $category->supplier_daily_limit);

        $this->putJson(route('manager.next-load.links.update', $category), ['next_load_product_id' => 352, 'supplier_mode' => 'local_first', 'supplier_daily_limit' => ''])
            ->assertOk();
        $this->assertNull($category->refresh()->supplier_daily_limit);
        $this->putJson(route('manager.next-load.links.update', $category), ['next_load_product_id' => 352, 'supplier_mode' => 'local_first', 'supplier_daily_limit' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('supplier_daily_limit');

        $this->deleteJson(route('manager.next-load.links.destroy', $category))->assertOk();
        $category->refresh();
        $this->assertNull($category->next_load_product_id);
        $this->assertSame('local_only', $category->supplier_mode);
    }

    public function test_restock_adds_available_cards(): void
    {
        $category = $this->linkedCategory();
        $this->createResponses[] = ['status' => 'Success', 'data' => [
            'order_id' => 77, 'status' => 'Complete', 'quantity' => 2, 'card_price' => '0.000', 'order_amount' => '0.000',
            'items' => [
                ['product_sn' => 'S1', 'product_pin' => 'PIN-R1-'.uniqid(), 'price' => '0.000'],
                ['product_sn' => 'S2', 'product_pin' => 'PIN-R2-'.uniqid(), 'price' => '0.000'],
            ],
        ]];

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('manager.next-load.links.restock', $category), ['quantity' => 2])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(2, Card::where('card_category_id', $category->id)->where('status', true)->count());
        $this->assertSame(NextLoadOrder::PURPOSE_RESTOCK, NextLoadOrder::where('card_category_id', $category->id)->value('purpose'));

        $this->postJson(route('manager.next-load.links.restock', $category), ['quantity' => 500])->assertStatus(422);
    }

    public function test_release_and_audited_reveal_emails_pin_without_returning_it(): void
    {
        Mail::fake();
        config(['services.nextload.pin_reveal_email' => 'pins@example.com']);
        Settings::set('orders.notification_email', 'ops@example.com');
        Settings::set('notifications.email_enabled', true);

        $category = $this->linkedCategory();
        $order = $this->completeOrder($category);
        $item = $order->items()->first();
        $this->actingAs($this->admin, 'admin');

        $this->postJson(route('manager.next-load.orders.reveal', [$order, $item]), ['reason' => 'Customer support ticket 12'])
            ->assertOk()
            ->assertJsonMissing(['pin', 'serial'])
            ->assertJsonPath('success', true);
        $this->assertDatabaseHas('system_activity_logs', ['action' => 'next_load.pin_revealed', 'subject_id' => $order->id]);
        Mail::assertSent(NextLoadPinRevealMail::class, function (NextLoadPinRevealMail $mail) {
            return $mail->hasTo('pins@example.com')
                && $mail->item->pin === 'PIN-ADMIN-1'
                && $mail->reason === 'Customer support ticket 12';
        });
        Mail::assertSent(NextLoadSecurityAlertMail::class, function (NextLoadSecurityAlertMail $mail) {
            $body = implode(' ', array_map(fn ($v) => (string) $v, $mail->details));

            return ! str_contains($body, 'PIN-ADMIN-1')
                && ($mail->details['Reason'] ?? null) === 'Customer support ticket 12';
        });

        $other = $this->completeOrder($category, 'PIN-ADMIN-2');
        $this->postJson(route('manager.next-load.orders.reveal', [$other, $item]), ['reason' => 'wrong order'])->assertNotFound();

        $this->postJson(route('manager.next-load.orders.release', $order))->assertOk();
        $this->assertSame(1, Card::where('next_load_order_item_id', $item->id)->where('status', true)->count());
        $this->postJson(route('manager.next-load.orders.release', $order))->assertStatus(422);
    }

    public function test_reveal_requires_admin_role_reason_and_configured_email(): void
    {
        config(['services.nextload.pin_reveal_email' => 'pins@example.com']);
        $category = $this->linkedCategory();
        $order = $this->completeOrder($category);
        $item = $order->items()->first();

        $staff = $this->userWithCapabilities(['access-dashboard', 'manage-gift-cards', 'manage-next-load'], 'sales');
        $this->actingAs($staff, 'admin')
            ->postJson(route('manager.next-load.orders.reveal', [$order, $item]), ['reason' => 'looking up a code'])
            ->assertForbidden();

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('manager.next-load.orders.reveal', [$order, $item]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        config(['services.nextload.pin_reveal_email' => '']);
        $this->postJson(route('manager.next-load.orders.reveal', [$order, $item]), ['reason' => 'need the code'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unrecordable_manager_sale_is_held_not_released_on_refresh(): void
    {
        Mail::fake();
        Settings::set('orders.notification_email', 'ops@example.com');
        Settings::set('notifications.email_enabled', true);

        $category = $this->linkedCategory();
        $store = StoresProfile::factory()->create();
        $this->createResponses[] = ['status' => 'Success', 'data' => [
            'order_id' => 5555, 'status' => 'InProgress', 'quantity' => 0, 'card_price' => '0.000', 'items' => [],
        ]];
        $this->actingAs($this->admin, 'admin');

        $this->postJson(route('manager.orders.sell.card'), [
            'card_category_id' => $category->id,
            'store_profile_id' => $store->id,
            'buyer_phone' => '01099990001',
            'buyer_name' => 'Broken Store',
            'price' => 100,
        ])->assertStatus(202);

        $supplierOrder = NextLoadOrder::where('card_category_id', $category->id)->sole();
        $store->delete();

        $this->fetchResponses[] = ['status' => 'Success', 'data' => [[
            'status' => 'Complete', 'price' => '0.000', 'totalamount' => '0.000',
            'items' => [['product_sn' => 'SN', 'product_pin' => 'PIN-HOLD-'.uniqid(), 'price' => '0.000']],
        ]]];

        $this->postJson(route('manager.next-load.orders.refresh', $supplierOrder))
            ->assertOk()
            ->assertJsonPath('success', true);

        $supplierOrder->refresh();
        $this->assertNotNull($supplierOrder->held_at);
        $this->assertNull($supplierOrder->consumed_at);
        $this->assertSame(0, Card::where('card_category_id', $category->id)->where('status', true)->count());
        Mail::assertSent(NextLoadSecurityAlertMail::class);
    }

    public function test_pending_manager_sale_is_recorded_when_refresh_completes_it(): void
    {
        $category = $this->linkedCategory();
        $store = StoresProfile::factory()->create();
        $this->createResponses[] = ['status' => 'Success', 'data' => [
            'order_id' => 4242, 'status' => 'InProgress', 'quantity' => 0, 'card_price' => '0.000', 'items' => [],
        ]];
        $this->actingAs($this->admin, 'admin');

        $this->postJson(route('manager.orders.sell.card'), [
            'card_category_id' => $category->id,
            'store_profile_id' => $store->id,
            'buyer_phone' => '01099990000',
            'buyer_name' => 'Counter Buyer',
            'price' => 100,
        ])->assertStatus(202)->assertJsonPath('pending', true);

        $supplierOrder = NextLoadOrder::where('card_category_id', $category->id)->sole();
        $this->assertSame($this->admin->id, $supplierOrder->requested_by);
        $this->assertSame('Counter Buyer', $supplierOrder->sale_context['buyer_name']);
        $this->assertSame($store->id, (int) $supplierOrder->sale_context['store_profile_id']);

        $this->fetchResponses[] = ['status' => 'Success', 'data' => [[
            'status' => 'Complete', 'price' => '0.000', 'totalamount' => '0.000',
            'items' => [['product_sn' => 'SN', 'product_pin' => 'PIN-REF-'.uniqid(), 'price' => '0.000']],
        ]]];
        $this->postJson(route('manager.next-load.orders.refresh', $supplierOrder))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee('recorded in the Sell Log');

        $card = Card::where('card_category_id', $category->id)->sole();
        $this->assertFalse($card->status);
        $this->assertDatabaseHas('orders', ['card_id' => $card->id, 'seller_id' => $this->admin->id, 'buyer_name' => 'Counter Buyer', 'store_profile_id' => $store->id]);
        $this->assertNotNull($supplierOrder->refresh()->consumed_at);
    }

    public function test_release_records_a_waiting_manager_sale_instead_of_stocking_it(): void
    {
        $category = $this->linkedCategory();
        $store = StoresProfile::factory()->create();
        $order = $this->completeOrder($category, 'PIN-WAIT-'.uniqid());
        $order->update([
            'storefront_order_id' => null,
            'storefront_line_key' => null,
            'requested_by' => $this->admin->id,
            'sale_context' => ['store_profile_id' => $store->id, 'buyer_phone' => '0101', 'buyer_name' => 'Waiting', 'price' => 100],
        ]);

        $this->actingAs($this->admin, 'admin')
            ->postJson(route('manager.next-load.orders.release', $order))
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(0, Card::where('card_category_id', $category->id)->where('status', true)->count());
        $this->assertDatabaseHas('orders', ['buyer_name' => 'Waiting', 'seller_id' => $this->admin->id]);
    }

    private function linkedCategory(): CardCategory
    {
        return CardCategory::create([
            'name' => 'Linked '.uniqid(),
            'price' => 100,
            'supplier_mode' => CardCategory::MODE_SUPPLIER_ONLY,
            'next_load_product_id' => 266,
        ]);
    }

    private function completeOrder(CardCategory $category, string $pin = 'PIN-ADMIN-1'): NextLoadOrder
    {
        $order = NextLoadOrder::create([
            'reference' => 'adm-'.uniqid(),
            'next_load_order_id' => (string) random_int(100, 999),
            'card_category_id' => $category->id,
            'product_id' => 266,
            'quantity' => 1,
            'delivered_quantity' => 1,
            'status' => NextLoadOrder::STATUS_COMPLETE,
            'purpose' => NextLoadOrder::PURPOSE_SALE,
            'storefront_order_id' => 'so-adm-'.uniqid(),
            'storefront_line_key' => 'line',
        ]);
        $order->items()->create(['serial' => 'SERIAL-'.uniqid(), 'pin' => $pin, 'pin_hash' => Card::hashCode($pin.uniqid()), 'price' => '0.000']);

        return $order;
    }

    private function userWithRole(string $roleName): User
    {
        return $this->userWithCapabilities(
            app(RolePermissionService::class)->defaultMatrix()[$roleName] ?? [],
            $roleName
        );
    }

    /**
     * @param  list<string>  $capabilities
     */
    private function userWithCapabilities(array $capabilities, string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $role->capabilities = $capabilities;
        $role->save();
        $user = User::factory()->create();
        $user->roles()->sync([$role->id]);

        return $user->fresh()->load('roles');
    }
}
