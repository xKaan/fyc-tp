<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\ToolCallingPort;

/**
 * Décorateur : essaie les niveaux dans l'ordre (en ligne, puis local). Le
 * troisième niveau, sans IA, est dans le contrôleur.
 */
final class RepliLlm implements ToolCallingPort
{
    /** @param  list<array{ToolCallingPort, CoupeCircuit}>  $niveaux */
    public function __construct(private readonly array $niveaux) {}

    public function next(array $messages, array $tools): AssistantTurn
    {
        $derniere = null;

        foreach ($this->niveaux as [$llm, $circuit]) {
            if (! $circuit->autorise()) {
                continue;
            }

            try {
                $tour = $llm->next($messages, $tools);
                $circuit->succes();

                return $tour;
            } catch (LlmCallFailed $e) {
                $circuit->echec();
                $derniere = $e;
            }
        }

        // Tous les circuits sont ouverts : aucun appel n'a été tenté.
        throw $derniere ?? LlmCallFailed::unreachable('repli');
    }
}
