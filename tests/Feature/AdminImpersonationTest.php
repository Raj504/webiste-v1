<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminAuth;
use App\Models\AdminImpersonation;
use App\Models\Gym;
use App\Models\User;
use App\Services\Admin\ImpersonationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "Log in as owner" from the admin panel, and its access log.
 *
 * Runs migrate:fresh, so it ONLY runs on SQLite and skips itself on anything
 * else. Run it with a throwaway file, never your real database:
 *
 *   DB_CONNECTION=sqlite DB_DATABASE=/path/to/throwaway.sqlite php artisan test --filter=AdminImpersonationTest
 */
class AdminImpersonationTest extends TestCase
{
    private User $owner;
    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite') {
            $this->markTestSkipped('This test wipes the database. Run it on SQLite only.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);

        $this->owner = User::create([
            'role'  => 'owner',
            'name'  => 'Test Owner',
            'phone' => '9000000022',
            'email' => 'owner@example.com',
        ]);

        $this->gym = Gym::create([
            'user_id'      => $this->owner->id,
            'name'         => 'Test Gym',
            'city'         => 'Rishikesh',
            'area'         => 'Tapovan',
            'address_text' => '1 Test Road',
            'lat'          => 30.1,
            'lng'          => 78.3,
            'monthly_rate' => 1500,
            'status'       => 'active',
        ]);
    }

    private function asAdmin(): self
    {
        return $this->withSession([AdminAuth::SESSION_KEY => true]);
    }

    /** Presses the button and returns the plain code from the redirect. */
    private function startVisit(bool $allowChanges = false): string
    {
        $fields = [
            'admin_name' => 'Asha',
            'reason'     => 'Ticket 123: cannot see bookings',
        ];

        if ($allowChanges) {
            $fields['allow_changes'] = '1';
        }

        $response = $this->asAdmin()->post(route('admin.gyms.impersonate', $this->gym), $fields);

        $response->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['code'];
    }

    private function exchange(string $code)
    {
        return $this->postJson('/api/admin/impersonation/exchange', ['code' => $code]);
    }

    /** Calls the API with a bearer token, forgetting the user the last call cached. */
    private function api(string $token, string $method, string $uri)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)->json($method, $uri);
    }

    public function test_the_button_needs_an_admin_session(): void
    {
        $this->post(route('admin.gyms.impersonate', $this->gym), [
            'admin_name' => 'Asha',
            'reason'     => 'Ticket 123',
        ])->assertRedirect(route('admin.login'));

        $this->assertSame(0, AdminImpersonation::count());
    }

    public function test_a_name_and_a_reason_are_required(): void
    {
        $this->asAdmin()
            ->post(route('admin.gyms.impersonate', $this->gym), ['admin_name' => '', 'reason' => ''])
            ->assertSessionHasErrors(['admin_name', 'reason']);

        $this->assertSame(0, AdminImpersonation::count());
    }

    public function test_pressing_the_button_logs_the_visit_and_sends_the_code_to_the_website(): void
    {
        $code = $this->startVisit();

        $visit = AdminImpersonation::first();
        $this->assertSame('Asha', $visit->admin_name);
        $this->assertSame('Ticket 123: cannot see bookings', $visit->reason);
        $this->assertSame($this->gym->id, $visit->gym_id);
        $this->assertSame($this->owner->id, $visit->owner_id);
        $this->assertNotNull($visit->ip_address);

        // Only the hash is stored, never the code itself.
        $this->assertSame(hash('sha256', $code), $visit->code_hash);
        $this->assertNotSame($code, $visit->code_hash);
        $this->assertSame('waiting', $visit->statusLabel());
    }

    public function test_the_code_swaps_for_an_owner_token_exactly_once(): void
    {
        $code = $this->startVisit();

        $first = $this->exchange($code);
        $first->assertOk()
            ->assertJsonPath('data.user.id', $this->owner->id)
            ->assertJsonPath('data.impersonation.read_only', true)
            ->assertJsonPath('data.impersonation.gym_id', $this->gym->id);
        $this->assertNotEmpty($first->json('data.access_token'));

        $this->exchange($code)->assertStatus(401)->assertJsonPath('code', 'impersonation_code_invalid');

        $visit = AdminImpersonation::first();
        $this->assertSame('active', $visit->statusLabel());
        $this->assertNotNull($visit->token_id);
    }

    public function test_an_old_code_does_not_work(): void
    {
        $code = $this->startVisit();

        AdminImpersonation::query()->update(['code_expires_at' => now()->subSecond()]);

        $this->exchange($code)->assertStatus(401);
        $this->assertSame('unused', AdminImpersonation::first()->statusLabel());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_a_wrong_code_does_not_work(): void
    {
        $this->startVisit();

        $this->exchange('not-the-code')->assertStatus(401);
    }

    public function test_the_borrowed_session_can_read_but_not_change_anything(): void
    {
        $token = $this->exchange($this->startVisit())->json('data.access_token');

        $this->api($token, 'GET', '/api/auth/me')->assertOk();

        $this->api($token, 'POST', '/api/owner/gym/qr-code/regenerate')
            ->assertStatus(403)
            ->assertJsonPath('code', 'impersonation_read_only');
    }

    public function test_a_visit_is_view_only_unless_changes_were_allowed(): void
    {
        $this->startVisit();

        $this->assertTrue(AdminImpersonation::first()->read_only);
    }

    public function test_a_visit_opened_with_changes_allowed_can_change_things(): void
    {
        $response = $this->exchange($this->startVisit(true));

        $response->assertOk()->assertJsonPath('data.impersonation.read_only', false);
        $this->assertFalse(AdminImpersonation::first()->read_only);

        // The POST that is refused with 403 in a view only visit goes through.
        $this->api($response->json('data.access_token'), 'POST', '/api/owner/gym/qr-code/regenerate')
            ->assertOk();
    }

    public function test_a_visit_with_changes_allowed_still_ends_at_its_time_limit(): void
    {
        $token = $this->exchange($this->startVisit(true))->json('data.access_token');

        AdminImpersonation::query()->update(['expires_at' => now()->subMinute()]);

        $this->api($token, 'POST', '/api/owner/gym/qr-code/regenerate')->assertStatus(401);
    }

    public function test_exit_signs_out_and_is_written_to_the_log(): void
    {
        $token = $this->exchange($this->startVisit())->json('data.access_token');

        $this->api($token, 'POST', '/api/auth/logout')->assertOk();

        $visit = AdminImpersonation::first();
        $this->assertSame('signed_out', $visit->ended_how);
        $this->assertNotNull($visit->ended_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_the_session_stops_working_after_its_time_limit(): void
    {
        $token = $this->exchange($this->startVisit())->json('data.access_token');

        AdminImpersonation::query()->update(['expires_at' => now()->subMinute()]);

        $this->api($token, 'GET', '/api/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'impersonation_ended');

        $this->assertSame('expired', AdminImpersonation::first()->ended_how);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_a_normal_owner_token_is_not_made_read_only(): void
    {
        $token = $this->owner->createToken('mobile', ['role:owner'])->plainTextToken;

        // The same POST that the guard refuses for a borrowed token goes through.
        $this->api($token, 'POST', '/api/owner/gym/qr-code/regenerate')
            ->assertOk();
    }

    public function test_the_owner_logging_in_normally_does_not_cut_off_the_admin_session(): void
    {
        $token = $this->exchange($this->startVisit())->json('data.access_token');

        // What a real owner login does to old tokens (LoginService::loginUser).
        $this->owner->tokens()->where('name', 'mobile')->delete();

        $this->api($token, 'GET', '/api/auth/me')->assertOk();
    }

    public function test_the_access_log_page_lists_who_opened_what(): void
    {
        $this->exchange($this->startVisit());

        $this->asAdmin()->get(route('admin.impersonations'))
            ->assertOk()
            ->assertSee('Asha')
            ->assertSee('Test Gym')
            ->assertSee('Ticket 123: cannot see bookings')
            ->assertSee('Open now')
            ->assertSee('View only');
    }

    public function test_the_gym_page_shows_the_login_as_owner_form(): void
    {
        $this->asAdmin()->get(route('admin.gyms.show', $this->gym))
            ->assertOk()
            ->assertSee('Log in as owner');
    }
}
