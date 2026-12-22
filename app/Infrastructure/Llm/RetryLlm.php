<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\ToolCallingPort;
use Illuminate\Support\Sleep;

/**
 * Décorateur : rejoue un appel au modèle quand l'erreur est temporaire.
 * Il ne rejoue jamais les outils : ils s'exécutent plus loin, dans la boucle.
 */
final class RetryLlm implements ToolCallingPort
{
    /** Au-delà, on n'attend pas : le repli répond plus vite. */
    private const ATTENTE_MAX_SECONDES = 10;

    public function __construct(
        private readonly ToolCallingPort $suivant,
        private readonly int $essais = 3,
    ) {}

    public function next(array $messages, array $tools): AssistantTurn
    {
        for ($essai = 1; ; $essai++) {
            try {
                return $this->suivant->next($messages, $tools);
            } catch (LlmCallFailed $e) {
                if (! $e->reessayable || $essai >= $this->essais || $e->retryAfter > self::ATTENTE_MAX_SECONDES) {
                    throw $e;
                }

                Sleep::for($this->attente($essai, $e->retryAfter))->milliseconds();
            }
        }
    }

    /** Durée en millisecondes avant l'essai suivant. */
    private function attente(int $essai, ?int $retryAfter = null): int
    {
        $plafond = min(8000, 500 * 2 ** $essai);

        // Retry-After est un minimum : on n'attend jamais moins.
        return max(random_int(0, $plafond), ($retryAfter ?? 0) * 1000);
    }
}
