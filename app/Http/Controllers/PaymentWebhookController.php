<?php

namespace App\Http\Controllers;

use App\Services\OnlinePaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Réception des notifications signées des prestataires de paiement (M09). */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, OnlinePaymentService $service): Response
    {
        $status = $service->handleWebhook($gateway, $request);

        return response($status === 200 ? 'OK' : '', $status);
    }
}
