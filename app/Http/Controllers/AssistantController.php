<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Assistant\ChatAssistant;
use App\Services\Assistant\KnowledgeStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssistantController
{
    public function chat(Request $request, ChatAssistant $assistant): JsonResponse
    {
        $input = $request->validate([
            'message' => ['required','string','max:80000'],
            'history' => ['sometimes','array','list','max:8'],
            'history.*' => ['required','array:role,content'],
            'history.*.role' => ['required','in:user,assistant'],
            'history.*.content' => ['required','string','max:3000'],
            'save' => ['sometimes','boolean'],
        ]);
        return response()->json($assistant->send(trim($input['message']), $input['history'] ?? [], (bool) ($input['save'] ?? false)));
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
