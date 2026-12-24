<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Services\UpstreamClient;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('R', 32)),
            'tapin.dashboard_password' => 's3',
            'tapin.dashboard_user' => 'admin',
            'tapin.database_key' => str_repeat('11', 32),
        ]);
    }

    public function test_dashboard_routes_and_authentication(): void
    {
        $this->get('/')->assertOk()->assertSee('ورود به داشبورد');
        $this->get('/postal')->assertRedirect(rtrim(config('app.url'), '/') . '/');
        $this->get('/api/post/profiles')->assertUnauthorized()->assertJsonStructure(['error']);
        $this->post('/', ['username' => 'admin', 'password' => 'wrong'])->assertUnauthorized();
        $this->post('/', ['username' => 'admin', 'password' => 's3'])->assertStatus(303);
        $this->get('/')->assertOk()->assertSee('گزارش‌گیری مالی')->assertSee('تست API تاپین');
        $this->get('/postal')->assertOk()->assertSee('data-section="postal"', false);
        $this->get('/woocommerce')->assertOk()->assertSee('data-section="woocommerce"', false);
        $this->get('/financial')->assertOk()->assertSee('گزارش شارژ پنل');
        $this->post('/logout')->assertStatus(303);
        $this->get('/api/woo/profiles')->assertUnauthorized();
    }

    public function test_request_validation_and_financial_session_isolation(): void
    {
        config(['tapin.dashboard_password' => '']);
        $this->get('/')->assertOk()->assertSee('گزارش‌گیری مالی');
        $this->get('/api/post/unknown')->assertNotFound()->assertJsonStructure(['error']);
        $this->get('/api/post/run')->assertStatus(405);
        $this->post('/api/post/run')->assertStatus(415);
        $this->withHeader('Sec-Fetch-Site', 'cross-site')->postJson('/api/post/run', ['endpoint' => 'shop_list'])->assertStatus(415);
        $this->flushHeaders();
        $this->postJson('/api/post/run', ['endpoint' => 'shop_list', 'timeout' => 61])->assertStatus(400);
        $this->postJson('/financial/process', ['batch' => str_repeat('f', 48), 'version' => 0, 'size' => 50])->assertStatus(400);
        $this->postJson('/financial/report', ['report' => str_repeat('f', 48), 'page' => 1])->assertStatus(400);
    }

    public function test_woocommerce_orders_export_contains_filterable_orders_and_items(): void
    {
        $input = ['orders'=>[[
            'number'=>'0012', 'name'=>'=1+1', 'phone'=>'09120000000', 'total'=>'125.50',
            'items'=>[['name'=>'نمونه', 'sku'=>'0007', 'quantity'=>2, 'total'=>'125.50']],
        ]]];
        $this->postJson('/woocommerce/export', $input)->assertUnauthorized();
        config(['tapin.dashboard_password'=>'', 'tapin.creator_password'=>'']);
        $response = $this->postJson('/woocommerce/export', $input)->assertOk()->assertDownload('woocommerce-orders.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'tapin-woo-xlsx-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $orders = $book->getSheet(0);
            $items = $book->getSheet(1);
            self::assertCount(1, $orders->getTableCollection());
            self::assertCount(1, $items->getTableCollection());
            self::assertSame('0012', $orders->getCell('A2')->getValue());
            self::assertSame('s', $orders->getCell('E2')->getDataType());
            self::assertSame('09120000000', $orders->getCell('G2')->getValue());
            self::assertEquals(125.50, $orders->getCell('N2')->getValue());
            self::assertSame('0012', $items->getCell('A2')->getValue());
            self::assertSame('0007', $items->getCell('C2')->getValue());
            self::assertEquals(2, $items->getCell('F2')->getValue());
        } finally {
            unlink($path);
        }
    }

    public function test_woocommerce_check_preserves_the_original_error_json(): void
    {
        config(['tapin.dashboard_password'=>'', 'tapin.creator_password'=>'']);
        $upstream = new class extends UpstreamClient {
            public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array
            {
                return ['status'=>403, 'body'=>'{"code":"rest_forbidden", "data":{"status":403,"token":"ck_fixture"}}'];
            }
        };
        $this->app->instance(UpstreamClient::class, $upstream);
        $input = ['limit'=>10, 'values'=>['site'=>'https://store.example.com', 'key'=>'ck_fixture', 'secret'=>'cs_fixture']];
        foreach (['run', 'details'] as $action) {
            $this->postJson('/api/woo/'.$action, $input)->assertStatus(502)
                ->assertJsonPath('upstream.status', 403)
                ->assertJsonPath('upstream.body', '{"code":"rest_forbidden", "data":{"status":403,"token":"[redacted]"}}');
        }
    }

    public function test_mixin_lists_and_creates_orders_with_the_documented_authorization(): void
    {
        config(['tapin.creator_password'=>'']);
        $fixture = new class extends UpstreamClient {
            public array $calls = [];
            public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array
            {
                $this->calls[] = [$url, $method, $auth, $body];
                return ['status'=>200, 'body'=>match (count($this->calls)) {
                    1 => '{"data":[{"id":21}],"pagination":{"has_next":true}}',
                    2 => '{"header":{"id":21},"cart":{"items":[{"product_name":"Sample"}]}}',
                    default => '{"status":"success","data":{"id":42}}',
                }];
            }
        };
        $this->app->instance(UpstreamClient::class, $fixture);
        $input = ['values'=>['site'=>'https://mixin.example.com', 'token'=>'fixture-token']];
        $this->postJson('/api/mixin/run', $input + ['page'=>2])->assertOk()->assertJsonPath('data.0.id', 21);
        $this->postJson('/api/mixin/order-detail', $input + ['orderId'=>21])->assertOk()
            ->assertJsonPath('cart.items.0.product_name', 'Sample');
        $order = ['first_name'=>'نمونه','last_name'=>'آزمایشی','province'=>'تهران','city'=>'تهران',
            'address'=>'آدرس نمونه','postcode'=>'0123456789','phone'=>'09120000000','shipping_title'=>'پست',
            'shipping_price'=>10000,'items'=>[['product_id'=>7,'quantity'=>2,'price'=>50000]]];
        $this->postJson('/api/mixin/create-orders', $input + ['order'=>$order])->assertOk()->assertJsonPath('data.id', 42);
        self::assertSame('https://mixin.example.com/api/v4/orders/?page=2&page_size=50&ordering=-id', $fixture->calls[0][0]);
        self::assertSame('https://mixin.example.com/api/v4/orders/21/', $fixture->calls[1][0]);
        self::assertSame(['https://mixin.example.com/api/v4/orders/', 'POST', 'Api-Key fixture-token'],
            array_slice($fixture->calls[2], 0, 3));
        self::assertSame($order, json_decode($fixture->calls[2][3], true));

        $this->postJson('/mixin/export', ['orders'=>[['number'=>'21','items'=>[['name'=>'Sample']]]]])
            ->assertOk()->assertDownload('mixin-orders.xlsx');
    }

    private function fixture(): UpstreamClient
    {
        $fixture = new class extends UpstreamClient {
            public array $calls = [];
            public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array
            {
                $this->calls[] = compact('url', 'method', 'auth', 'body');
                $result = str_contains($url, '/orders?') ? [[
                    'id' => 12, 'number' => 'W12', 'status' => 'completed',
                    'billing' => ['city' => 'تهران', 'state' => 'THR'],
                    'shipping' => ['city' => 'کرج', 'state' => 'ABZ'],
                ], ['id' => 13]]
                    : (str_contains($url, '/orders/batch') ? [] : ['entries' => ['list' => [['id' => 99]]]]);
                return ['status' => 200, 'body' => json_encode($result, JSON_THROW_ON_ERROR)];
            }
        };
        $this->app->instance(UpstreamClient::class, $fixture);
        return $fixture;
    }

    public function test_shipping_and_woocommerce_use_the_original_upstream_contract(): void
    {
        config(['tapin.dashboard_password' => '']);
        $fixture = $this->fixture();
        foreach (['post', 'tipax', 'rail'] as $service) {
            $this->postJson('/api/' . $service . '/run', [
                'endpoint' => 'shop_list', 'body' => '{"count":5}', 'values' => ['auth' => 'jwt fixture'],
            ])->assertOk()->assertJsonPath('captured.shop_id', '99');
        }
        foreach ($fixture->calls as $call) {
            self::assertSame('POST', $call['method']);
            self::assertSame('jwt fixture', $call['auth']);
            self::assertSame('{"count":5}', $call['body']);
        }
        $this->postJson('/api/woo/run', ['limit' => 2, 'values' => [
            'site' => 'https://store.example.com/install', 'key' => 'ck_fixture', 'secret' => 'cs_fixture',
        ]])->assertOk()->assertJsonPath('scope', 'write')->assertJsonPath('orders.0.number', 'W12')
            ->assertJsonPath('orders.0.billing_city', 'تهران')
            ->assertJsonPath('orders.0.billing_state', 'THR')
            ->assertJsonPath('orders.0.shipping_city', 'کرج')
            ->assertJsonPath('orders.0.shipping_state', 'ABZ')
            ->assertJsonPath('orders.1.shipping_city', null);
        self::assertSame('https://store.example.com/install/wp-json/wc/v3/orders?per_page=2', $fixture->calls[3]['url']);
        self::assertSame('Basic ' . base64_encode('ck_fixture:cs_fixture'), $fixture->calls[3]['auth']);
        self::assertSame('{"create":[],"update":[],"delete":[]}', $fixture->calls[4]['body']);
    }

    public function test_woocommerce_mutation_and_payment_contracts_with_fixtures(): void
    {
        config(['tapin.dashboard_password' => '']);
        $fixture = new class extends UpstreamClient {
            public array $calls = [];
            public function upstream(string $url, int $deadline, string $method = 'GET', ?string $auth = null, ?string $body = null): array
            {
                $this->calls[] = compact('url', 'method', 'auth', 'body');
                $result = match (true) {
                    $method === 'OPTIONS' => ['schema' => ['properties' => ['status' => ['enum' => ['pending']]]]],
                    str_contains($url, '/orders/batch') => ['create' => [['id' => 213, 'status' => 'pending']]],
                    str_contains($url, '/products?') => [['id' => 7, 'name' => 'Fixture product', 'price' => '17', 'weight' => '1.2']],
                    default => ['data' => ['payman_authority' => 'payman_fixture', 'code' => 100]],
                };
                return ['status' => 200, 'body' => json_encode($result, JSON_THROW_ON_ERROR)];
            }
        };
        $this->app->instance(UpstreamClient::class, $fixture);
        $values = ['site' => 'https://store.example.com', 'key' => 'ck_fixture', 'secret' => 'cs_fixture'];
        $this->postJson('/api/woo/order-products', ['values' => $values])->assertOk()->assertJsonPath('items.0.id', 7);
        $order = ['values' => $values, 'count' => 1, 'productId' => 7, 'quantity' => 2, 'status' => 'pending'];
        $this->postJson('/api/woo/create-orders', $order)->assertOk()->assertJsonPath('orders.0.id', 213);
        $order['count'] = 21;
        $this->postJson('/api/woo/create-orders', $order)->assertStatus(400);
        self::assertSame(['create' => [['status' => 'pending', 'line_items' => [['product_id' => 7, 'quantity' => 2]]]]],
            json_decode($fixture->calls[2]['body'], true));
        $payman = ['merchant_id' => str_repeat('a', 36), 'mobile' => '09120000000', 'expire_at' => '2027-05-01',
            'max_daily_count' => '3', 'max_monthly_count' => '10', 'max_amount' => '1000000', 'callback_url' => 'https://example.com/callback'];
        $this->postJson('/api/post/run', ['endpoint' => 'payman_request', 'body' => json_encode($payman),
            'values' => ['auth' => 'jwt fixture']])->assertOk();
        self::assertSame('https://api.zarinpal.com/pg/v4/payman/request.json', $fixture->calls[3]['url']);
        self::assertSame('jwt fixture', $fixture->calls[3]['auth']);
        self::assertSame($payman, json_decode($fixture->calls[3]['body'], true));
    }

    public function test_existing_profiles_and_scoped_drafts_survive_migration(): void
    {
        if (getenv('TAPIN_TEST_MYSQL') !== '1') $this->markTestSkipped('Use an isolated MySQL database with TAPIN_TEST_MYSQL=1.');
        config(['tapin.dashboard_password' => '']);
        $fixture = $this->fixture();
        DB::beginTransaction();
        try {
            $key = hex2bin(str_repeat('11', 32));
            $nonce = str_repeat('X', 12);
            $secret = openssl_encrypt('{"auth":"jwt legacy","shop_id":"77"}', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
            $id = DB::table('profiles')->insertGetId([
                'service' => 'post', 'name' => 'Legacy fixture', 'data' => base64_encode($nonce . $tag . $secret),
            ]);
            $this->postJson('/api/post/profile-details', ['profileId' => $id])->assertExactJson([
                'name' => 'Legacy fixture', 'values' => ['shop_id' => '77'],
            ]);
            $this->postJson('/api/post/run', [
                'profileId' => $id, 'endpoint' => 'shop_list', 'body' => '{"shop":"{{shop_id}}"}',
                'values' => ['auth' => 'replacement', 'shop_id' => '1'],
            ])->assertOk();
            self::assertSame('jwt legacy', $fixture->calls[0]['auth']);
            self::assertSame('{"shop":77}', $fixture->calls[0]['body']);
            $this->postJson('/api/post/drafts', [
                'profileId' => $id, 'endpoint' => 'shop_list', 'body' => '{"count":2}',
            ])->assertOk();
            $this->postJson('/api/post/drafts', [
                'profileId' => $id, 'operation' => 'load',
            ])->assertExactJson(['shop_list' => '{"count":2}']);
            $this->postJson('/api/post/drafts', ['profileId' => $id, 'operation' => 'reset-all'])->assertOk();
            $this->postJson('/api/post/drafts', ['profileId' => $id, 'operation' => 'load'])->assertExactJson([]);
        } finally {
            DB::rollBack();
        }
    }
}
