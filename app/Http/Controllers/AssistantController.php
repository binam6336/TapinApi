<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Assistant\ChatAssistant;
use App\Services\Assistant\ChatAttachment;
use App\Services\Assistant\KnowledgeStore;
use App\Services\AppError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssistantController
{
    public function chat(Request $request, ChatAssistant $assistant): JsonResponse
    {
        if (is_string($request->input('history'))) {
            $request->merge(['history' => json_decode($request->input('history'), true)]);
        }
        $input = $request->validate([
            'message' => ['present','string','max:80000'],
            'attachment' => ['sometimes','file','max:2048'],
            'attachment_token' => ['sometimes','string','regex:/^[0-9a-f]{32}$/D'],
            'history' => ['sometimes','array','list','max:8'],
            'history.*' => ['required','array:role,content'],
            'history.*.role' => ['required','in:user,assistant'],
            'history.*.content' => ['required','string','max:3000'],
            'save' => ['sometimes','boolean'],
        ]);
        $attachment = null;
        if ($request->hasFile('attachment')) {
            $attachment = ChatAttachment::read($request->file('attachment')) + ['fresh'=>true];
        } elseif (isset($input['attachment_token'])) {
            $stored = $request->session()->get('assistant_attachment');
            if (($stored['token'] ?? null) !== $input['attachment_token']) {
                throw new AppError(422, 'پیوست قبلی در دسترس نیست. دوباره آن را انتخاب کنید.');
            }
            $attachment = $stored['content'] + ['fresh'=>false];
        }
        $message = trim($input['message']);
        if (mb_strlen($message) + mb_strlen($attachment['text'] ?? '') > ChatAttachment::MAX_CHARS) {
            throw new AppError(422, 'مجموع متن پیام و فایل نباید از ۸۰٬۰۰۰ نویسه بیشتر باشد.');
        }
        $result = $assistant->send($message, $input['history'] ?? [], (bool) ($input['save'] ?? false), $attachment);
        if ($attachment !== null && $attachment['fresh']) {
            $token = bin2hex(random_bytes(16));
            unset($attachment['fresh']);
            $request->session()->put('assistant_attachment', ['token'=>$token, 'content'=>$attachment]);
            $result += ['attachment' => ['token'=>$token, 'name'=>$attachment['name']]];
        }
        return response()->json($result);
    }

    public function index(Request $request, KnowledgeStore $store): JsonResponse
    {
        $input = $request->validate(['q'=>['sometimes','string','max:250'], 'before'=>['sometimes','integer','min:1']]);
        return response()->json($store->browse(trim($input['q'] ?? ''), (int) ($input['before'] ?? 0)));
    }

    public function show(int $id, KnowledgeStore $store): JsonResponse
    {
        return response()->json($store->find($id));
    }

    public function update(Request $request, int $id, KnowledgeStore $store): JsonResponse
    {
        $input = $request->validate(['title'=>['required','string','max:240'], 'body'=>['required','string','max:80000']]);
        return response()->json($store->update($id, trim($input['title']), trim($input['body'])));
    }

    public function destroy(int $id, KnowledgeStore $store): JsonResponse
    {
        $store->delete($id);
        return response()->json(['ok' => true]);
    }

    public function rules(Request $request, KnowledgeStore $store): JsonResponse
    {
        if ($request->isMethod('GET')) return response()->json($store->preferences());
        $input = $request->validate(['instructions'=>['present','string','max:4000'],
            'auto_learn'=>['required','boolean'], 'auto_correct'=>['required','boolean']]);
        return response()->json($store->setPreferences($input));
    }
}
