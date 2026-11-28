<?php

namespace Tests\Feature;

use App\Mail\AdminLoginOtpMail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminLoginTotpTest extends TestCase
{
    use DatabaseTransactions;

    private Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'auth_otp.login_method' => 'otp',
            'auth_otp.totp_required' => true,
            'auth_otp.totp_issuer' => 'Games Spot',
            'auth_otp.totp_max_attempts' => 5,
        ]);
        $this->adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['capabilities' => ['access-dashboard', 'manage-users']]
        );
    }

    private function staff(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'email' => 'staff_'.uniqid().'@example.com',
            'is_active' => 1,
            'password' => Hash::make('password'),
        ], $overrides));
        $user->roles()->attach($this->adminRole->id);

        return $user;
    }

    private function issueOtp(User $user, string $code = '123456'): void
    {
        $user->login_otp_hash = Hash::make($code);
        $user->login_otp_expires_at = now()->addMinutes(10);
        $user->save();
    }

    private function passOtp(User $user, string $code = '123456')
    {
        return $this->post(route('manager.login.otp.verify'), [
            'email' => $user->email,
            'code' => $code,
        ]);
    }

    private function currentCode(User $user): string
    {
        return (new Google2FA)->getCurrentOtp((string) $user->fresh()->totp_secret);
    }

    public function test_otp_verify_stops_for_authenticator_setup(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);

        $this->passOtp($user)
            ->assertRedirect(route('manager.login.totp'));

        $this->assertGuest('admin');
        $this->get(route('manager.dashboard'))->assertRedirect(route('manager.login'));

        $this->get(route('manager.login.totp'))
            ->assertOk()
            ->assertSee('Scan this QR code', false)
            ->assertSee('data:image/svg+xml;base64,', false);

        $user->refresh();
        $this->assertNotEmpty($user->totp_secret);
        $this->assertNull($user->totp_confirmed_at);
    }

    public function test_valid_code_enrolls_and_starts_the_session(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);
        $this->get(route('manager.login.totp'));

        $code = $this->currentCode($user);

        $this->post(route('manager.login.totp.verify'), ['code' => $code])
            ->assertRedirect(route('manager.dashboard'));

        $this->assertAuthenticatedAs($user, 'admin');
        $user->refresh();
        $this->assertNotNull($user->totp_confirmed_at);
        $this->assertNotNull($user->totp_last_timestamp);
        $this->get(route('manager.dashboard'))->assertOk();
    }

    public function test_spaced_code_is_accepted(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);
        $this->get(route('manager.login.totp'));
        $code = $this->currentCode($user);
        $spaced = substr($code, 0, 3).' '.substr($code, 3);

        $this->post(route('manager.login.totp.verify'), ['code' => $spaced])
            ->assertRedirect(route('manager.dashboard'));
    }

    public function test_later_login_asks_for_a_code_without_a_qr(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);
        $this->get(route('manager.login.totp'));
        $first = $this->currentCode($user);
        $this->post(route('manager.login.totp.verify'), ['code' => $first])->assertRedirect(route('manager.dashboard'));

        $this->post(route('manager.logout'));
        $this->assertGuest('admin');

        $user->refresh();
        $this->issueOtp($user, '654321');
        $this->passOtp($user, '654321')->assertRedirect(route('manager.login.totp'));

        $this->get(route('manager.login.totp'))
            ->assertOk()
            ->assertSee('Enter the 6-digit code from Google Authenticator', false)
            ->assertDontSee('Scan this QR code', false);

        $this->post(route('manager.login.totp.verify'), ['code' => $first])
            ->assertRedirect(route('manager.login.totp'))
            ->assertSessionHasErrors('code');
        $this->assertGuest('admin');
    }

    public function test_wrong_code_does_not_confirm_or_sign_in(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);

        $this->post(route('manager.login.totp.verify'), ['code' => '000000'])
            ->assertRedirect(route('manager.login.totp'))
            ->assertSessionHasErrors('code');

        $this->assertGuest('admin');
        $this->assertNull($user->fresh()->totp_confirmed_at);
    }

    public function test_too_many_wrong_codes_require_signing_in_again(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('manager.login.totp.verify'), ['code' => '000000'])
                ->assertRedirect(route('manager.login.totp'));
        }

        $this->post(route('manager.login.totp.verify'), ['code' => '000000'])
            ->assertRedirect(route('manager.login'));

        $this->get(route('manager.login.totp'))
            ->assertRedirect(route('manager.login'));
        $this->assertNull($user->fresh()->totp_confirmed_at);
    }

    public function test_password_login_also_requires_authenticator(): void
    {
        config(['auth_otp.login_method' => 'both']);
        $phone = '010'.substr(uniqid(), -8);
        $user = $this->staff([
            'phone' => $phone,
            'password' => Hash::make('secret-pass'),
        ]);

        $this->post(route('manager.login.submit'), [
            'phone' => $phone,
            'password' => 'secret-pass',
        ])->assertRedirect(route('manager.login.totp'));

        $this->assertGuest('admin');
        $this->get(route('manager.login.totp'))->assertOk()->assertSee('Scan this QR code', false);
        $this->assertNotEmpty($user->fresh()->totp_secret);
    }

    public function test_customer_never_reaches_the_authenticator_step(): void
    {
        config(['auth_otp.login_method' => 'both']);
        $role = Role::firstOrCreate(['name' => 'customer']);
        $phone = '011'.substr(uniqid(), -8);
        $user = User::factory()->create([
            'phone' => $phone,
            'email' => 'customer_'.uniqid().'@example.com',
            'is_active' => 1,
            'password' => Hash::make('secret-pass'),
        ]);
        $user->roles()->attach($role->id);

        $this->post(route('manager.login.submit'), [
            'phone' => $phone,
            'password' => 'secret-pass',
        ])->assertRedirect(route('manager.login'))
            ->assertSessionHasErrors();

        $this->assertGuest('admin');
        $this->assertNull($user->fresh()->totp_secret);
    }

    public function test_authenticator_without_a_pending_sign_in_returns_to_login(): void
    {
        $this->get(route('manager.login.totp'))
            ->assertRedirect(route('manager.login'));

        $this->post(route('manager.login.totp.verify'), ['code' => '123456'])
            ->assertRedirect(route('manager.login'));
    }

    public function test_regenerate_replaces_an_unconfirmed_secret(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);
        $this->get(route('manager.login.totp'));
        $old = $this->currentCode($user);

        $this->post(route('manager.login.totp.regenerate'))
            ->assertRedirect(route('manager.login.totp'));

        $this->post(route('manager.login.totp.verify'), ['code' => $old])
            ->assertSessionHasErrors('code');

        $this->post(route('manager.login.totp.verify'), ['code' => $this->currentCode($user)])
            ->assertRedirect(route('manager.dashboard'));
    }

    public function test_admin_can_reset_authenticator_and_force_a_new_qr(): void
    {
        $user = $this->staff();
        $this->issueOtp($user);
        $this->passOtp($user);
        $this->get(route('manager.login.totp'));
        $this->post(route('manager.login.totp.verify'), ['code' => $this->currentCode($user)]);
        $this->post(route('manager.logout'));

        $admin = $this->staff();
        $this->actingAs($admin, 'admin')
            ->post(route('manager.users.reset-authenticator', $user->id))
            ->assertRedirect();

        $this->actingAsGuest('admin');

        $user->refresh();
        $this->assertNull($user->totp_secret);
        $this->assertNull($user->totp_confirmed_at);
        $this->assertNotNull($user->auth_revoked_at);

        $this->issueOtp($user);
        $this->passOtp($user)->assertRedirect(route('manager.login.totp'));
        $this->get(route('manager.login.totp'))
            ->assertOk()
            ->assertSee('Scan this QR code', false);
    }

    public function test_non_admin_cannot_reset_authenticator(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'desk-totp-test'],
            ['capabilities' => ['access-dashboard', 'manage-users']]
        );
        $actor = User::factory()->create([
            'email' => 'desk_'.uniqid().'@example.com',
            'is_active' => 1,
        ]);
        $actor->roles()->attach($role->id);
        $user = $this->staff();

        $this->actingAs($actor, 'admin')
            ->post(route('manager.users.reset-authenticator', $user->id))
            ->assertForbidden();
    }

    public function test_otp_mail_is_unchanged_by_the_authenticator_step(): void
    {
        $user = $this->staff();

        $this->post(route('manager.login.otp.request'), ['email' => $user->email])
            ->assertRedirect(route('manager.login', ['step' => 'code']));

        Mail::assertSent(AdminLoginOtpMail::class);
    }
}
