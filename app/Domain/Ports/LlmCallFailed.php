<?php

declare(strict_types=1);

namespace App\Domain\Ports;

use RuntimeException;
use Throwable;

/**
 * Panne de l'appel au modèle, quelle qu'en soit la cause.
 *
 * Elle appartient au port, pas aux adaptateurs : le cœur métier l'attrape sans
 * rien savoir du fournisseur. Timeout, quota dépassé ou JSON inattendu : une
 * seule exception suffit à décider quoi montrer à l'utilisateur, et aucun
 * détail du fournisseur ne fuit dans le contrôleur.
 */
final class LlmCallFailed extends RuntimeException
{
    /** Codes d'un 429 de facturation : attendre ne le fera pas passer. */
    private const FACTURATION = [
        'insufficient_quota',
        'credit_balance_exhausted',
        'api_key_spend_limit_exceeded',
        'project_spend_limit_exceeded',
        'organization_spend_limit_exceeded',
        'organization_usage_limit_exceeded',
    ];

    private function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
        public readonly bool $reessayable = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function unreachable(string $provider, ?Throwable $previous = null): self
    {
        return new self("Le fournisseur [{$provider}] est injoignable.", reessayable: true, previous: $previous);
    }

    /**
     * @param  string  $retryAfter  l'en-tête Retry-After tel que reçu, vide s'il est absent
     * @param  list<mixed>  $codes  le code et le type d'erreur renvoyés par le fournisseur
     */
    public static function rejected(string $provider, int $status, string $retryAfter = '', array $codes = []): self
    {
        $facturation = array_intersect(array_filter($codes, is_string(...)), self::FACTURATION) !== [];

        return new self(
            "Le fournisseur [{$provider}] a répondu une erreur HTTP {$status}.",
            $status,
            // Seule la forme en secondes est lue : une date HTTP est ignorée.
            ctype_digit($retryAfter) ? (int) $retryAfter : null,
            in_array($status, [429, 503], true) && ! $facturation,
        );
    }

    public static function unexpectedPayload(string $provider): self
    {
        return new self("La réponse du fournisseur [{$provider}] n'a pas la forme attendue.");
    }
}
