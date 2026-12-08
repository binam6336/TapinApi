<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppError;
use App\Services\ConnectionSchema;
use App\Services\DashboardUsers;
use App\Services\UpstreamClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WalletDeductionTest extends TestCase
{
    private bool $started = false;
    private const CREDIT = '/api/v2/public/transaction/credit/';
    private const REGISTER = '/api/v2/public/order/post/register/';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TAPIN_TEST_MYSQL') !== '1') $this->markTestSkipped('Use an isolated MySQL database with TAPIN_TEST_MYSQL=1.');
        config([
            'app.key'=>'base64:'.base64_encode(str_repeat('R', 32)),
            'tapin.creator_user'=>'creator',
            'tapin.creator_password'=>'',
            'tapin.database_key'=>str_repeat('11', 32),
        ]);
        app(ConnectionSchema::class)->ensure(DB::connection());
        DashboardUsers::ensure(DB::connection());
        DB::beginTransaction();
        $this->started = true;
    }

    protected function tearDown(): void
    {
        if ($this->started) DB::rollBack();
        parent::tearDown();
    }

    private function fixture(array $responses): UpstreamClient
    {
        $fixture = new class($responses) extends UpstreamClient {
            public array $calls = [];
            public function __construct(private array $responses) {}

            public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array
            {
                $this->calls[] = [$method, $url, $auth, json_decode($body ?? '', true)];
                $response = array_shift($this->responses);
                if ($response instanceof AppError) throw $response;
                if (isset($response['status'], $response['body'])) return $response;
                return ['status'=>200, 'body'=>json_encode($response, JSON_THROW_ON_ERROR)];
            }
        };
        $this->app->instance(UpstreamClient::class, $fixture);
        return $fixture;
    }

    private function input(string $shop = '{{shop_id}}'): array
    {
        $id = $this->postJson('/api/post/profiles', [
            'name'=>'wallet-fixture',
            'values'=>['auth'=>'jwt saved-fixture', 'shop_id'=>'saved-shop-id'],
        ])->assertOk()->json('id');
        return ['profileId'=>$id, 'body'=>json_encode(['shop_id'=>$shop, 'manual_id'=>'wallet-fixture-order', 'pay_type'=>1])];
    }

    private function reply(array $entries, int $status = 200): array
    {
        return ['returns'=>['status'=>$status], 'entries'=>$entries];
    }

    public function test_order_is_registered_once_between_two_balance_reads_for_the_same_shop(): void
    {
        $input = $this->input('actual-shop-id');
        $fixture = $this->fixture([
            $this->reply(['credit'=>1000]),
            $this->reply(['total_price'=>700, 'order_id'=>42, 'barcode'=>'00123']),
            $this->reply(['credit'=>725]),
        ]);
        $this->get('/wallet')->assertOk()->assertSee('بررسی کسر کیف پول');
        $this->postJson('/wallet/run', $input + ['values'=>['auth'=>'attempted override']])->assertOk()
            ->assertJsonPath('before', 1000)->assertJsonPath('cost', 700)->assertJsonPath('after', 725)
            ->assertJsonPath('deducted', 275)->assertJsonPath('orderState', 'accepted')->assertJsonPath('order.status', 200)
            ->assertJsonPath('manualId', 'wallet-fixture-order')->assertJsonMissing(['auth'=>'jwt saved-fixture']);
        self::assertSame([
            ['POST', 'https://api.tapin.ir'.self::CREDIT, 'jwt saved-fixture', ['shop_id'=>'actual-shop-id']],
            ['POST', 'https://api.tapin.ir'.self::REGISTER, 'jwt saved-fixture', [
                'shop_id'=>'actual-shop-id', 'manual_id'=>'wallet-fixture-order', 'pay_type'=>1,
            ]],
            ['POST', 'https://api.tapin.ir'.self::CREDIT, 'jwt saved-fixture', ['shop_id'=>'actual-shop-id']],
        ], $fixture->calls);
    }

    public function test_default_wallet_order_is_sent_without_a_manual_id(): void
    {
        $input = $this->input();
        $input['body'] = '{"shop_id":"{{shop_id}}","pay_type":1}';
        $fixture = $this->fixture([
            $this->reply(['credit'=>1000]),
            $this->reply(['total_price'=>700, 'order_id'=>42]),
            $this->reply(['credit'=>700]),
        ]);

        $this->postJson('/wallet/run', $input)->assertOk()
            ->assertJsonPath('manualId', null)->assertJsonPath('deducted', 300);
        self::assertSame(['shop_id'=>'saved-shop-id', 'pay_type'=>1], $fixture->calls[1][3]);
    }

    public function test_successful_tapin_response_accepts_integral_numbers_in_provider_formats(): void
    {
        $input = $this->input();
        $fixture = $this->fixture([
            ['status'=>200, 'body'=>'{"returns":{"status":200},"entries":{"credit":57590390.0,"limitation":70000000,"is_online_payment":false}}'],
            ['status'=>200, 'body'=>'{"returns":{"status":200.0},"entries":{"total_price":"00390.00","order_id":42}}'],
            ['status'=>200, 'body'=>"\xEF\xBB\xBF".'{"returns":{"status":"200.0"},"entries":{"credit":5.759e7}}'],
        ]);
        $this->postJson('/wallet/run', $input)->assertOk()
            ->assertJsonPath('before', 57590390)->assertJsonPath('after', 57590000)
            ->assertJsonPath('cost', 390)->assertJsonPath('deducted', 390)
            ->assertJsonPath('orderState', 'accepted')->assertJsonPath('balanceFailure', null);
        self::assertCount(3, $fixture->calls);
    }

    public function test_unsuccessful_or_fractional_credit_does_not_start_order_registration(): void
    {
        $input = $this->input();
        $fixture = $this->fixture([
            ['status'=>200, 'body'=>'{"returns":{"status":200},"entries":{"credit":57590390.5}}'],
            ['status'=>200, 'body'=>'{"returns":{"status":349.0},"entries":{"credit":57590390.0}}'],
            ['status'=>503, 'body'=>'{"returns":{"status":200.0},"entries":{"credit":57590390.0}}'],
        ]);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/wallet/run', $input)->assertStatus(502)->assertJsonPath('balanceFailure.stage', 'before');
        }
        self::assertSame(array_fill(0, 3, 'https://api.tapin.ir'.self::CREDIT), array_column($fixture->calls, 1));
    }

    public function test_credit_failure_and_parallel_checks_do_not_register_an_order(): void
    {
        $input = $this->input();
        $fixture = $this->fixture([[
            'status'=>200, 'body'=>'{"returns":{"status":349,"message":"invalid authorization: jwt saved-fixture"}}',
        ]]);
        $lock = Cache::lock('tapin-wallet:'.hash('sha256', 'saved-shop-id'), 30);
        self::assertTrue($lock->get());
        try {
            $this->postJson('/wallet/run', $input)->assertConflict();
            self::assertCount(0, $fixture->calls);
        } finally {
            $lock->release();
        }
        $this->postJson('/wallet/run', $input)->assertStatus(502)
            ->assertJsonPath('balanceFailure.stage', 'before')->assertJsonPath('balanceFailure.response.status', 200)
            ->assertJsonPath('balanceFailure.response.body', '{"returns":{"status":349,"message":"invalid authorization: jwt [redacted]"}}');
        self::assertSame([['POST', 'https://api.tapin.ir'.self::CREDIT, 'jwt saved-fixture', ['shop_id'=>'saved-shop-id']]], $fixture->calls);
    }

    public function test_ambiguous_register_still_reads_credit_and_incomplete_after_preserves_the_order(): void
    {
        $input = $this->input();
        $fixture = $this->fixture([
            $this->reply(['credit'=>1000]), new AppError(504, 'timeout fixture'), $this->reply(['credit'=>800]),
            $this->reply(['credit'=>900]), $this->reply(['total_price'=>100, 'order_id'=>7]),
            ['status'=>503, 'body'=>'<h1>Gateway unavailable</h1>'],
            $this->reply(['credit'=>800]), $this->reply(['total_price'=>50, 'order_id'=>8]), new AppError(504, 'timeout fixture'),
        ]);
        $this->postJson('/wallet/run', $input)->assertOk()
            ->assertJsonPath('orderState', 'unknown')->assertJsonPath('order', null)
            ->assertJsonPath('cost', null)->assertJsonPath('deducted', 200);
        $this->postJson('/wallet/run', $input)->assertOk()
            ->assertJsonPath('orderState', 'accepted')->assertJsonPath('cost', 100)
            ->assertJsonPath('after', null)->assertJsonPath('deducted', null)
            ->assertJsonPath('balanceFailure.stage', 'after')->assertJsonPath('balanceFailure.response.status', 503)
            ->assertJsonPath('balanceFailure.response.body', '<h1>Gateway unavailable</h1>');
        $this->postJson('/wallet/run', $input)->assertOk()
            ->assertJsonPath('balanceFailure.stage', 'after')->assertJsonPath('balanceFailure.response', null);
        self::assertCount(9, $fixture->calls);
    }

    public function test_saved_post_and_wallet_permissions_are_both_required(): void
    {
        config(['tapin.creator_password'=>'creator-fixture']);
        foreach ([
            'post-only'=>['view.post'], 'wallet-only'=>['view.wallet'], 'both'=>['view.post','view.wallet'],
        ] as $name => $permissions) {
            app(DashboardUsers::class)->query()->insert([
                'username'=>$name, 'password_hash'=>password_hash('member-fixture', PASSWORD_BCRYPT),
                'permissions'=>json_encode($permissions, JSON_THROW_ON_ERROR),
            ]);
            $this->post('/', ['username'=>$name, 'password'=>'member-fixture'])->assertStatus(303);
            if ($name === 'both') {
                $this->get('/')->assertOk()->assertSee('بررسی کسر کیف پول');
                $this->get('/wallet')->assertOk();
                $this->postJson('/wallet/run', ['profileId'=>0])->assertStatus(400);
            } else {
                $this->get('/')->assertOk()->assertDontSee('بررسی کسر کیف پول');
                $this->get('/wallet')->assertForbidden();
                $this->postJson('/wallet/run', ['profileId'=>0])->assertForbidden();
            }
            $this->post('/logout')->assertStatus(303);
        }
    }
}
