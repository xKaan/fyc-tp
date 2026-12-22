<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\ToolCallingPort;

/**
 * Doublure de panne : elle répond les codes HTTP demandés, dans l'ordre, puis
 * une réponse normale. Aucune requête réseau.
 */
final class PanneLlm implements ToolCallingPort
{
    /** Nombre d'appels reçus. */
    public int $appels = 0;

    /** @param  list<int>  $statuts */
    private function __construct(
        private array $statuts,
        private readonly bool $sansFin,
        private readonly string $retryAfter,
    ) {}

    /** Ex. suite([429, 503]) : deux échecs puis une réponse. */
    public static function suite(array $statuts, string $retryAfter = ''): self
    {
        return new self($statuts, false, $retryAfter);
    }

    public static function toujours(int $statut, string $retryAfter = ''): self
    {
        return new self([$statut], true, $retryAfter);
    }

    public function next(array $messages, array $tools): AssistantTurn
    {
        $this->appels++;
        $statut = $this->sansFin ? $this->statuts[0] : array_shift($this->statuts);

        if ($statut !== null) {
            throw LlmCallFailed::rejected('panne', $statut, $this->retryAfter);
        }

        return AssistantTurn::text('Réponse après la panne.');
    }
}
