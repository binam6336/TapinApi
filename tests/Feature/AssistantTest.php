<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Assistant\KnowledgeStore;
use App\Services\Assistant\KnowledgeText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AssistantTest extends TestCase
{
    private bool $started = false;
    private ?int $committedEntry = null;

    private function prepare(bool $seedSearch = false): void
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
        DB::beginTransaction();
        $this->started = true;
        $this->putJson('/assistant/rules', ['instructions'=>'', 'auto_learn'=>true, 'auto_correct'=>true])->assertOk();
    }

    protected function tearDown(): void
    {
        if ($this->started) DB::rollBack();
        if ($this->committedEntry !== null) DB::table(KnowledgeStore::TABLE)->where('id', $this->committedEntry)->delete();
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
        Http::fakeSequence('model.example.test/*')
            ->push($this->response(['entries'=>$plan]))
            ->push($this->response(['entries'=>$plan]))
            ->push($this->response(['entries'=>[['first'=>1, 'last'=>1, 'title'=>'عنوان', 'kind'=>'note']]]))
            ->push($this->response(['entries'=>[['first'=>1, 'last'=>2, 'title'=>'شرح پیوسته', 'kind'=>'note']]]));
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
}
