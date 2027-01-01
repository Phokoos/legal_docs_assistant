<?php

namespace App\Http\Controllers;

use App\Exceptions\ChatFailedException;
use App\Services\Chat\ContractChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __invoke(Request $request, ContractChat $chat): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        try {
            return response()->json($chat->ask($data['message']));
        } catch (ChatFailedException $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 502);
        }
    }
}
