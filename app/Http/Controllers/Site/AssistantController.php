<?php

namespace App\Http\Controllers\Site;

use App\Ai\SiteAssistant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Assistant du site public (M19) : réponses tirées des contenus publiés, sinon orientation vers un conseiller. */
class AssistantController extends Controller
{
    public function ask(Request $request, SiteAssistant $assistant): JsonResponse
    {
        abort_unless(SiteAssistant::enabled(), 404);
        $data = $request->validate(['question' => ['required', 'string', 'min:3', 'max:500']]);
        $answer = $assistant->ask($data['question'], app()->getLocale());

        return response()->json([
            ...$answer,
            'message' => $answer['answered']
                ? __('Voici les informations de notre site qui correspondent à votre question :')
                : __('Je n\'ai pas trouvé de réponse fiable sur notre site. Un conseiller peut vous répondre :'),
            'human' => ['contact' => lroute('contact'), 'phone' => company('phones')[0] ?? null, 'whatsapp' => company('whatsapp')],
        ]);
    }
}
