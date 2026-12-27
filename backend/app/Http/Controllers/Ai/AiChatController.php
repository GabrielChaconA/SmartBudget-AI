<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\SendChatMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class AiChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conversations = Conversation::where('user_id', $request->user()->id)
            ->latest('updated_at')->limit(50)->get();

        return response()->json($conversations->map($this->summary(...)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $conversation = $this->owned($request, $id);

        // Los 200 más recientes, en orden cronológico.
        $messages = $conversation->messages()->reorder('id', 'desc')->limit(200)->get()->reverse()->values();

        return response()->json($this->summary($conversation) + [
            'messages' => $messages->map($this->message(...)),
        ]);
    }

    public function store(SendChatMessageRequest $request, ChatService $chat): JsonResponse
    {
        $user = $request->user();
        $conversation = $request->filled('conversation_id')
            ? $this->owned($request, $request->integer('conversation_id'))
            : null;

        // Una respuesta a la vez por usuario: cada una ocupa el modelo local.
        $lock = Cache::lock("ai-chat:{$user->id}", config('services.ai.timeout') + 30);
        if (! $lock->get()) {
            return response()->json([
                'message' => 'Espera a que termine la respuesta anterior.',
                'error' => ['code' => 'ai_busy'],
            ], 429);
        }

        try {
            $result = $chat->send($user, $conversation, $request->string('message')->trim()->value(), $request->input('language') ?? 'es');
        } finally {
            $lock->release();
        }

        return response()->json([
            'conversation' => $this->summary($result['conversation']),
            'message' => $this->message($result['reply']),
        ], 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        $conversation = $this->owned($request, $id);
        $conversation->messages()->delete();
        $conversation->delete();

        return response()->noContent();
    }

    /** 404 (no 403) si es de otro usuario: no se revela que existe. */
    private function owned(Request $request, int $id): Conversation
    {
        return Conversation::where('user_id', $request->user()->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function summary(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'updated_at' => $conversation->updated_at,
        ];
    }

    /** @return array<string, mixed> */
    private function message(Message $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->sender === 'user' ? 'user' : 'assistant',
            'content' => $message->content,
            'created_at' => $message->created_at,
        ];
    }
}
