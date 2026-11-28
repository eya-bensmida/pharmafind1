<?php

namespace App\Http\Controllers;

use App\Services\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    /** Clé de session de l'historique de conversation. */
    private const HISTORY_KEY = 'chatbot_history';

    /** Nombre maximum d'éléments conservés (user + model). */
    private const HISTORY_MAX_ITEMS = 8;

    /** Durée de vie d'un échange dans l'historique (secondes). */
    private const HISTORY_TTL = 900; // 15 minutes

    public function send(Request $request, ChatbotService $chatbot): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        // Espaces multiples / retours à la ligne -> un seul espace.
        $message = trim(preg_replace('/\s+/u', ' ', $validated['message']) ?? '');

        if ($message === '') {
            return response()->json([
                'success' => false,
                'reply' => 'Veuillez écrire un message.',
            ], 422);
        }

        $history = $this->loadHistory($request);

        $result = $chatbot->reply($message, $history);

        // On ne mémorise que les vrais échanges, pas les messages d'erreur.
        if ($result['ok']) {
            $history[] = ['role' => 'user', 'text' => $message, 'at' => time()];
            $history[] = ['role' => 'model', 'text' => $result['reply'], 'at' => time()];

            $request->session()->put(
                self::HISTORY_KEY,
                array_slice($history, -self::HISTORY_MAX_ITEMS)
            );
        }

        return response()->json([
            'success' => $result['ok'],
            'reply' => $result['reply'],
        ]);
    }

    /**
     * Historique de la session, sans les échanges trop anciens.
     */
    private function loadHistory(Request $request): array
    {
        $history = $request->session()->get(self::HISTORY_KEY, []);

        if (!is_array($history)) {
            return [];
        }

        $limit = time() - self::HISTORY_TTL;

        return array_values(array_filter(
            $history,
            fn ($item) => is_array($item) && ($item['at'] ?? 0) >= $limit
        ));
    }
}