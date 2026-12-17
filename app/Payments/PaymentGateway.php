<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Http\Request;

/**
 * Contrat d'un prestataire de paiement (agrégateur mobile money, carte, etc.).
 * Ajouter un prestataire = écrire un adaptateur qui implémente ce contrat et le déclarer dans config/payments.php,
 * sans toucher à la facturation : les paiements réussis passent tous par OnlinePaymentService puis PaymentService.
 */
interface PaymentGateway
{
    /** Identifiant court, utilisé dans l'URL de notification (/webhooks/paiements/{name}). */
    public function name(): string;

    /** L'adaptateur peut-il servir dans cet environnement (clés présentes, mode autorisé) ? */
    public function available(): bool;

    /** Moyens proposés : 'mobile_money', 'card'. */
    public function methods(): array;

    /**
     * Démarre la transaction chez le prestataire. Pour la carte, renvoie l'URL de la page hébergée par le prestataire :
     * aucune donnée de carte ne passe par les serveurs ELECINFO.
     */
    public function initiate(OnlinePayment $payment, string $returnUrl): InitiationResult;

    /** Vérifie la signature d'une notification reçue. */
    public function verifyWebhook(Request $request): bool;

    /** Lit une notification vérifiée. */
    public function parseWebhook(Request $request): WebhookEvent;

    /** Remboursement total ou partiel chez le prestataire. */
    public function refund(OnlinePayment $payment, float $amount, string $reason): RefundResult;
}
