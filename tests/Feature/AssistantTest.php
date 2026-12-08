<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Assistant\KnowledgeStore;
use App\Services\Assistant\KnowledgeText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class AssistantTest extends TestCase
{
    private bool $started = false;
    private ?int $committedEntry = null;
    private array $searchEntries = [];

    private function prepare(bool $seedSearch = false, array $entries = []): void
    {
        if (getenv('TAPIN_TEST_MYSQL') !== '1') $this->markTestSkipped('Use an isolated MySQL database with TAPIN_TEST_MYSQL=1.');
        config([
            'app.key'=>'base64:'.base64_encode(str_repeat('R', 32)), 'tapin.dashboard_password'=>'',
            'assistant.url'=>'https://model.example.test/v1/chat/completions',
            'assistant.model'=>'fixture-model', 'assistant.key'=>'fixture-key',
        ]);
        KnowledgeStore::ensure(DB::connection());
        if ($seedSearch) {
            // InnoDB full-text indexes expose committed content to subsequent requests.
            app(KnowledgeStore::class)->save([['title'=>'زمان آزمایشی ارسال', 'body'=>'زمان آزمایشی ارسال: دوشنبه', 'kind'=>'note']]);
            $this->committedEntry = (int) DB::table(KnowledgeStore::TABLE)->where('title', 'زمان آزمایشی ارسال')->value('id');
        }
        if ($entries) {
            app(KnowledgeStore::class)->save($entries);
            $this->searchEntries = DB::table(KnowledgeStore::TABLE)->whereIn('title', array_column($entries, 'title'))
                ->pluck('id', 'title')->all();
        }
        DB::beginTransaction();
        $this->started = true;
        $this->putJson('/assistant/rules', ['instructions'=>'', 'auto_learn'=>true, 'auto_correct'=>true])->assertOk();
    }

    protected function tearDown(): void
    {
        if ($this->started) DB::rollBack();
        if ($this->committedEntry !== null) DB::table(KnowledgeStore::TABLE)->where('id', $this->committedEntry)->delete();
        if ($this->searchEntries) DB::table(KnowledgeStore::TABLE)->whereIn('id', $this->searchEntries)->delete();
        Sleep::fake(false);
        parent::tearDown();
    }

    private function response(array $content): array
    {
        return ['choices'=>[['finish_reason'=>'stop', 'message'=>['content'=>json_encode($content, JSON_UNESCAPED_UNICODE)]]]];
    }

    public function test_persian_conversational_save_requires_an_actual_command(): void
    {
        self::assertSame('آدرس فروشگاه نمونه', KnowledgeText::savePayload('این رو به عنوان دانشنامه سیو کن: آدرس فروشگاه نمونه'));
        self::assertSame('', KnowledgeText::savePayload('لطفاً این رو تو دانشنامه ذخیره کن'));
        self::assertSame('متن راهنما', KnowledgeText::savePayload("متن راهنما\nاین رو به دانشنامه اضافه کن"));
        self::assertNull(KnowledgeText::savePayload('وقتی بگم تو دانشنامه ذخیره کن چه میشه؟'));
        self::assertNull(KnowledgeText::savePayload('این رو تو دانشنامه ذخیره نکن'));
    }

    public function test_fifty_questions_round_trip_and_invalid_plan_is_atomic(): void
    {
        $this->prepare();
        $lines = $plan = [];
        for ($i = 1; $i <= 50; $i++) {
            $lines[] = "سوال: بسته آزمایشی {$i}؟\nپاسخ: دستورالعمل مخصوص {$i}.";
            $plan[] = ['first'=>2*$i-1, 'last'=>2*$i, 'title'=>"بسته آزمایشی {$i}؟", 'kind'=>'qa'];
        }
        Sleep::fake();
        $sequence = Http::fakeSequence('model.example.test/*')
            ->push($this->response(['entries'=>$plan]))
            ->push($this->response(['entries'=>$plan]));
        for ($i = 0; $i < 4; $i++) {
            $sequence->push($this->response(['entries'=>[['first'=>1, 'last'=>1, 'title'=>'عنوان', 'kind'=>'note']]]));
        }
        $sequence->push($this->response(['entries'=>[['first'=>1, 'last'=>2, 'title'=>'شرح پیوسته', 'kind'=>'note']]]));
        $message = 'این رو به عنوان دانشنامه سیو کن:'."\n".implode("\n", $lines);
        $this->postJson('/assistant/chat', ['message'=>$message])->assertOk()->assertJsonPath('saved', 50);
        $this->postJson('/assistant/chat', ['message'=>$message])->assertOk()
            ->assertJsonPath('saved', 0)->assertJsonPath('duplicates', 50);
        $this->postJson('/assistant/chat', ['message'=>$message])->assertStatus(502);
        self::assertSame(50, DB::table(KnowledgeStore::TABLE)->where('title', 'like', 'بسته آزمایشی %')->count());
        self::assertSame($lines[49], DB::table(KnowledgeStore::TABLE)->where('title', 'بسته آزمایشی 50؟')->value('body'));
        $this->postJson('/assistant/chat', [
            'message'=>'این رو به عنوان دانشنامه سیو کن',
            'history'=>[['role'=>'user','content'=>'روال آزمایشی؟'], ['role'=>'assistant','content'=>'ابتدا درخواست را بررسی کنید.']],
        ])->assertOk()->assertJsonPath('saved', 1);
        self::assertSame("سوال: روال آزمایشی؟\nپاسخ: ابتدا درخواست را بررسی کنید.",
            DB::table(KnowledgeStore::TABLE)->where('title', 'شرح پیوسته')->value('body'));
        Http::assertSent(static fn ($request) => $request->hasHeader('Authorization', 'Bearer fixture-key')
            && $request['model'] === 'fixture-model' && $request['stream'] === false);
    }

    public function test_chat_recovers_on_the_third_retry_and_saves_once(): void
    {
        $this->prepare();
        Sleep::fake();
        $message = 'مرکز آزمایشی سرویس عصرها فعال است.';
        Http::fakeSequence('model.example.test/*')
            ->pushFailedConnection()
            ->push([], 503)
            ->push($this->response(['answer'=>'']))
            ->push($this->response(['answer'=>'مرکز عصرها فعال است.', 'memory'=>[
                'type'=>'new', 'title'=>'ساعت مرکز آزمایشی', 'quote'=>$message,
            ]]));

        $this->postJson('/assistant/chat', ['message'=>$message])
            ->assertOk()->assertJsonPath('saved', 1);
        Sleep::assertSleptTimes(3);
        self::assertSame(1, DB::table(KnowledgeStore::TABLE)->where('body', $message)->count());
    }

    public function test_chat_stops_after_three_retries_or_immediately_on_invalid_credentials(): void
    {
        $this->prepare();
        Sleep::fake();
        $sequence = Http::fakeSequence('model.example.test/*');
        for ($i = 0; $i < 4; $i++) $sequence->push([], 503);
        $sequence->push([], 401);

        $this->postJson('/assistant/chat', ['message'=>'آزمون خطای موقت'])->assertStatus(502);
        Http::assertSentCount(4);
        Sleep::assertSleptTimes(3);

        $this->postJson('/assistant/chat', ['message'=>'آزمون خطای دسترسی'])->assertStatus(502)
            ->assertJsonPath('error', 'سرویس مدل دسترسی را نپذیرفت. کلید و مدل را بررسی کنید.');
        Http::assertSentCount(5);
        Sleep::assertSleptTimes(3);
    }

    public function test_auto_learning_correction_and_rule_preferences(): void
    {
        $this->prepare(seedSearch: true);
        $id = $this->committedEntry;
        $correction = ['type'=>'correct','id'=>$id,'old'=>'دوشنبه','replacement'=>'سه‌شنبه',
            'evidence'=>'اصلاح زمان آزمایشی ارسال: سه‌شنبه'];
        Http::fakeSequence('model.example.test/*')
            ->push($this->response(['answer'=>'ثبت شد.', 'memory'=>['type'=>'new','title'=>'شرح آزمایشی محصول',
                'quote'=>'وزن آزمایشی محصول پنج کیلو است.']]))
            ->push($this->response(['answer'=>'دوشنبه.', 'sources'=>[$id], 'memory'=>['type'=>'qa','id'=>$id,
                'quote'=>'زمان آزمایشی ارسال: دوشنبه']]))
            ->push($this->response(['answer'=>'زمان ارسال سه‌شنبه است.', 'sources'=>[$id], 'memory'=>$correction]))
            ->push($this->response(['answer'=>'پاسخ.', 'memory'=>['type'=>'new','title'=>'ساختگی', 'quote'=>'متن خارج از پیام']]))
            ->push($this->response(['answer'=>'پاسخ.', 'memory'=>['type'=>'new','title'=>'چاپ آزمایشی', 'quote'=>'چاپ آزمایشی فعال است.']]));
        $this->postJson('/assistant/chat', ['message'=>'وزن آزمایشی محصول پنج کیلو است.'])
            ->assertOk()->assertJsonPath('saved', 1);
        $question = 'زمان آزمایشی ارسال برای چه روزی است؟';
        $this->postJson('/assistant/chat', ['message'=>$question])->assertOk()->assertJsonPath('saved', 1);
        self::assertSame('زمان آزمایشی ارسال: دوشنبه',
            DB::table(KnowledgeStore::TABLE)->where('title', $question)->value('body'));
        $this->postJson('/assistant/chat', ['message'=>$correction['evidence']])
            ->assertOk()->assertJsonPath('updated', $id)->assertJsonPath('sources.0.id', $id);
        $this->getJson('/assistant/knowledge/'.$id)->assertOk()->assertJsonPath('body', 'زمان آزمایشی ارسال: سه‌شنبه');
        self::assertFalse(DB::table(KnowledgeStore::TABLE)->where('title', $question)->exists());
        $this->postJson('/assistant/chat', ['message'=>'سلام'])->assertOk()->assertJsonMissingPath('saved');
        $this->putJson('/assistant/rules', ['instructions'=>'کوتاه پاسخ بده', 'auto_learn'=>false, 'auto_correct'=>false])->assertOk();
        $this->getJson('/assistant/rules')->assertJsonPath('instructions', 'کوتاه پاسخ بده')->assertJsonPath('auto_learn', false);
        $this->postJson('/assistant/chat', ['message'=>'چاپ آزمایشی فعال است.'])->assertOk()->assertJsonMissingPath('saved');
        $this->patchJson('/assistant/knowledge/'.$id, ['title'=>'ارسال اصلاح‌شده','body'=>'جمعه'])
            ->assertOk()->assertJsonPath('body', 'جمعه');
        $this->deleteJson('/assistant/knowledge/'.$id)->assertOk();
        $this->getJson('/assistant/knowledge/'.$id)->assertNotFound();
    }

    public function test_exact_question_keeps_complementary_sources_and_retrieves_the_relevant_passage(): void
    {
        $question = 'شرایط مرجوعی کالاهای سفارشی چیست؟';
        $guide = 'استثنای کارگاه آزمایشی';
        $evidence = 'مرجوعی كالای سفارشی فقط تا سه روز پس از تحویل پذیرفته می‌شود.';
        $this->prepare(entries: [
            ['title'=>$question, 'body'=>'رسید خرید برای مرجوعی لازم است.', 'kind'=>'qa'],
            ['title'=>$guide, 'body'=>"شرح مرجوعی کلی. ".str_repeat('شرح خدمات کارگاه و بسته‌بندی. ', 160).$evidence,
                'kind'=>'note'],
            ['title'=>'شیوه بسته‌بندی مرجوعی در کارگاه', 'body'=>str_repeat('مرجوعی ', 300), 'kind'=>'note'],
        ]);
        $source = $this->searchEntries[$guide];
        Http::fakeSequence('model.example.test/*')->push($this->response([
            'answer'=>'با رسید خرید و تا سه روز پس از تحویل.', 'sources'=>[(string) $source, 999999999], 'memory'=>null,
        ]));
        $response = $this->postJson('/assistant/chat', ['message'=>$question])->assertOk()
            ->assertJsonPath('sources.0.id', $source)->assertJsonCount(1, 'sources');
        self::assertStringContainsString('سه روز', $response->json('answer'));
        Http::assertSent(static function ($request) use ($question, $guide, $evidence): bool {
            $prompt = $request['messages'][0]['content'];
            preg_match('/<reference_data>\n(.*?)\n<\/reference_data>/s', $prompt, $match);
            $knowledge = json_decode($match[1], true)['knowledge'];
            return $knowledge[0]['title'] === $question
                && $knowledge[1]['title'] === $guide && str_contains($knowledge[1]['body'], $evidence);
        });
        Http::assertSentCount(1);
    }

    public function test_followup_recovers_the_topic_without_saving_a_contextless_question(): void
    {
        $title = 'تمدید آزمایشی قرارداد نمایندگی';
        $answer = 'هزینه تمدید قرارداد نمایندگی شعبه شهرستان هفتصد هزار ریال است.';
        $this->prepare(entries: [['title'=>$title, 'body'=>$answer, 'kind'=>'note']]);
        $source = $this->searchEntries[$title];
        Http::fakeSequence('model.example.test/*')->push($this->response([
            'answer'=>$answer, 'sources'=>[$source], 'memory'=>['type'=>'qa', 'id'=>$source, 'quote'=>$answer],
        ]));
        $this->postJson('/assistant/chat', [
            'message'=>'برای شهرستان چقدره؟',
            'history'=>[
                ['role'=>'user', 'content'=>'مراحل تمدید قرارداد نمایندگی چیست؟'],
                ['role'=>'assistant', 'content'=>'اول درخواست تمدید ارسال کنید.'],
                ['role'=>'user', 'content'=>'هزینه‌اش چطور؟'],
                ['role'=>'assistant', 'content'=>'به محل شعبه بستگی دارد.'],
            ],
        ])->assertOk()->assertJsonPath('sources.0.id', $source)->assertJsonMissingPath('saved');
        Http::assertSentCount(1);
    }

    public function test_long_message_is_learned_without_a_save_command(): void
    {
        $this->prepare();
        $lines = $plan = [];
        for ($i = 1; $i <= 50; $i++) {
            $lines[] = "پرسش: روش جدید {$i}؟\nپاسخ: دستور تازهٔ مرحلهٔ {$i}.";
            $plan[] = ['first'=>2*$i-1,'last'=>2*$i,'title'=>"روال تازه {$i}",'kind'=>'qa'];
        }
        Http::fakeSequence('model.example.test/*')->push($this->response([
            'answer'=>'متن را دریافت کردم.', 'memory'=>['type'=>'records','entries'=>$plan],
        ]));
        $this->postJson('/assistant/chat', ['message'=>implode("\n", $lines)])
            ->assertOk()->assertJsonPath('saved', 50);
        self::assertSame($lines[49], DB::table(KnowledgeStore::TABLE)->where('title', 'روال تازه 50')->value('body'));
        Http::assertSentCount(1);
    }

    public function test_text_and_excel_attachments_are_extracted_locally(): void
    {
        $this->prepare();
        $memory = ['type'=>'records','entries'=>[['first'=>1,'last'=>1,'title'=>'قاعده آزمایشی فایل','kind'=>'note']]];
        Http::fakeSequence('model.example.test/*')
            ->push($this->response(['answer'=>'فایل را خواندم.', 'memory'=>$memory]))
            ->push($this->response(['answer'=>'پاسخ سؤال بعدی.', 'memory'=>$memory]))
            ->push($this->response(['answer'=>'جدول را خواندم.', 'memory'=>$memory]))
            ->push($this->response(['answer'=>'جدول را خواندم.', 'memory'=>$memory]));
        $md = $this->post('/assistant/chat', [
            'message'=>'اطلاعات جدید کارگاه', 'history'=>'[]',
            'attachment'=>UploadedFile::fake()->createWithContent('guide.md', '## شیوه تازهٔ ثبت سفارش'),
        ], ['Accept'=>'application/json'])->assertOk()->assertJsonPath('saved', 1)->assertJsonPath('attachment.name', 'guide.md');
        $this->postJson('/assistant/chat', ['message'=>'جزئیاتش چیست؟', 'attachment_token'=>$md->json('attachment.token')])
            ->assertOk()->assertJsonMissingPath('saved');
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([['عنوان', 'مقدار'], ['حداکثر وزن', 15]]);
        foreach (['xls'=>Xls::class, 'xlsx'=>Xlsx::class] as $extension => $writer) {
            $temporary = tmpfile();
            (new $writer($spreadsheet))->save(stream_get_meta_data($temporary)['uri']);
            rewind($temporary);
            $filename = 'rows.'.$extension;
            $file = UploadedFile::fake()->createWithContent($filename, stream_get_contents($temporary));
            fclose($temporary);
            $this->post('/assistant/chat', ['message'=>'فقط بررسی کن', 'history'=>'[]','attachment'=>$file],
                ['Accept'=>'application/json'])->assertOk()->assertJsonMissingPath('saved')->assertJsonPath('attachment.name', $filename);
            Http::assertSent(static function ($request) use ($filename): bool {
                $body = json_decode($request['messages'][count($request['messages']) - 1]['content'], true);
                return ($body['filename'] ?? null) === $filename
                    && str_contains(implode('', $body['source_blocks']), "حداکثر وزن\t15");
            });
        }
        $spreadsheet->disconnectWorksheets();
        self::assertSame('## شیوه تازهٔ ثبت سفارش', DB::table(KnowledgeStore::TABLE)
            ->where('title', 'قاعده آزمایشی فایل')->value('body'));
    }

    public function test_image_input_depends_on_explicit_model_configuration(): void
    {
        $this->prepare();
        $image = UploadedFile::fake()->image('fixture.png', 16, 16);
        Http::fakeSequence('model.example.test/*')->push($this->response(['answer'=>'تصویر را بررسی کردم.']));
        config(['assistant.vision'=>false]);
        $this->post('/assistant/chat', ['message'=>'','attachment'=>$image], ['Accept'=>'application/json'])
            ->assertStatus(422);
        Http::assertNothingSent();
        config(['assistant.vision'=>true]);
        $this->post('/assistant/chat', ['message'=>'','attachment'=>$image], ['Accept'=>'application/json'])
            ->assertOk()->assertJsonPath('attachment.name', 'fixture.png');
        Http::assertSent(static fn ($request): bool =>
            str_starts_with($request['messages'][1]['content'][1]['image_url']['url'] ?? '', 'data:image/png;base64,'));
    }
}
