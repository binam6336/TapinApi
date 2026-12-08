<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Services\DashboardUsers;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DashboardUsersTest extends TestCase
{
    private bool $started = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TAPIN_TEST_MYSQL') !== '1') $this->markTestSkipped('Use an isolated MySQL database with TAPIN_TEST_MYSQL=1.');
        config([
            'app.key'=>'base64:'.base64_encode(str_repeat('R', 32)),
            'tapin.creator_user'=>'creator',
            'tapin.creator_password'=>'fixture-creator',
            'tapin.dashboard_password'=>'legacy-password',
            'tapin.database_key'=>str_repeat('11', 32),
        ]);
        DashboardUsers::ensure(DB::connection());
        app(\App\Services\ConnectionSchema::class)->ensure(DB::connection());
        DB::beginTransaction();
        $this->started = true;
    }

    protected function tearDown(): void
    {
        if ($this->started) DB::rollBack();
        parent::tearDown();
    }

    private function login(string $username, string $password): void
    {
        $this->post('/', compact('username', 'password'))->assertStatus(303);
    }

    private function add(string $username, array $permissions): object
    {
        $this->post('/users', ['username'=>$username, 'password'=>'member-fixture', 'permissions'=>$permissions])->assertRedirect(route('users.index'));
        return app(DashboardUsers::class)->query()->where('username', $username)->firstOrFail();
    }

    public function test_creator_and_member_permissions_apply_to_cards_services_and_connection_mutations(): void
    {
        self::assertSame(43200, config('session.lifetime'));
        $this->get('/users')->assertRedirect();
        $this->login('creator', 'fixture-creator');
        $this->get('/users/create')->assertOk()->assertSee('تعریف کاربر');
        $member = $this->add('fixture-member', ['view.tipax', 'connection.tipax.delete']);
        self::assertNotSame('member-fixture', $member->password_hash);
        self::assertTrue(password_verify('member-fixture', $member->password_hash));
        $this->postJson('/users', ['username'=>'CREATOR', 'password'=>'member-fixture'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $id = $this->postJson('/api/tipax/profiles', ['name'=>'fixture-connection-rbac', 'values'=>[]])
            ->assertOk()->json('id');
        $this->post('/logout')->assertStatus(303);
        $this->login('fixture-member', 'member-fixture');
        $this->get('/')->assertOk()->assertSee('تست API تاپین')->assertDontSee('گزارش‌گیری مالی')
            ->assertDontSee('بررسی ووکامرس')->assertDontSee('کاربران');
        $this->get('/postal')->assertOk()->assertSee('&quot;tipax&quot;', false)->assertDontSee('&quot;post&quot;', false);
        foreach (['/financial','/woocommerce','/users'] as $path) $this->get($path)->assertForbidden();
        $this->postJson('/financial/process', [])->assertForbidden();
        $this->getJson('/api/post/profiles')->assertForbidden();
        $this->getJson('/api/tipax/profiles')->assertOk();
        $this->postJson('/api/tipax/profiles', ['name'=>'another', 'values'=>[]])->assertForbidden();
        $this->postJson('/api/tipax/profiles', ['profileId'=>$id, 'name'=>'another', 'values'=>[]])->assertForbidden();
        $this->postJson('/api/tipax/profile-details', ['profileId'=>$id])->assertForbidden();
        $this->postJson('/api/tipax/profile-order', ['ids'=>[$id]])->assertForbidden();
        $this->postJson('/api/tipax/drafts', ['profileId'=>$id, 'operation'=>'load'])->assertOk();
        $this->postJson('/api/tipax/drafts', ['profileId'=>$id, 'operation'=>'reset-all'])->assertForbidden();
        $this->postJson('/api/tipax/remove', ['profileId'=>$id])->assertOk();
    }

    public function test_delegation_cannot_escalate_and_revoked_access_and_password_apply_immediately(): void
    {
        $this->login('creator', 'fixture-creator');
        $manager = $this->add('fixture-manager', ['user.create', 'user.edit', 'view.post']);
        $protected = $this->add('fixture-finance', ['view.financial']);
        $this->post('/logout')->assertStatus(303);
        $this->login('fixture-manager', 'member-fixture');
        $this->postJson('/users', ['username'=>'escalation', 'password'=>'test', 'permissions'=>['view.financial']])->assertForbidden();
        $this->putJson('/users/'.$protected->id, ['username'=>'fixture-finance', 'password'=>'takeover'])->assertForbidden();
        $child = $this->add('fixture-child', ['view.post']);
        $this->get('/users/'.$child->id.'/edit')->assertOk()->assertSee('ذخیره تغییرات');
        $this->put('/users/'.$child->id, ['username'=>'fixture-child', 'password'=>'', 'permissions'=>[]])->assertRedirect();
        $this->deleteJson('/users/'.$child->id)->assertForbidden();
        app(DashboardUsers::class)->query()->where('id', $manager->id)->update(['permissions'=>'[]']);
        $this->get('/users')->assertForbidden();
        $this->get('/postal')->assertForbidden();
        app(DashboardUsers::class)->query()->where('id', $manager->id)->update(['password_hash'=>password_hash('changed', PASSWORD_BCRYPT)]);
        $this->get('/')->assertOk()->assertSee('ورود به داشبورد');
        $this->login('fixture-manager', 'changed');
        app(DashboardUsers::class)->query()->where('id', $manager->id)->delete();
        $this->get('/api/post/profiles')->assertUnauthorized();
    }

    public function test_blank_creator_password_disables_all_restrictions_with_members_present(): void
    {
        $this->login('creator', 'fixture-creator');
        $member = $this->add('fixture-blank-rule', []);
        $this->post('/logout')->assertStatus(303);
        config(['tapin.creator_password'=>'']);
        $this->get('/')->assertOk()->assertSee('گزارش‌گیری مالی')->assertSee('کاربران')->assertDontSee('خروج از داشبورد');
        $this->get('/users')->assertOk()->assertSee('fixture-blank-rule');
        $this->get('/api/post/profiles')->assertOk();
        $this->delete('/users/'.$member->id)->assertRedirect(route('users.index'));
    }
}
