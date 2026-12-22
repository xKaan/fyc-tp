<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Application\Prompt;
use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\ToolCallingPort;
use App\Domain\Ports\Usage;
use Illuminate\Support\Facades\Log;

/**
 * Décorateur : une ligne de journal par appel au modèle, retries compris.
 * Ni les messages ni la réponse ne sont journalisés.
 */
final class TracedLlm implements ToolCallingPort
{
    public function __construct(
        private readonly ToolCallingPort $suivant,
        private readonly Prompt $prompt,
        private readonly string $fournisseur,      // « en-ligne » ou « local »
        private readonly string $modeleDemande,
    ) {}

    public function next(array $messages, array $tools): AssistantTurn
    {
        $debut = hrtime(true);

        try {
            $tour = $this->suivant->next($messages, $tools);
        } catch (LlmCallFailed $e) {
            $this->ecrire('warning', $debut, ['resultat' => 'echec', 'erreur' => $e->getMessage()]);

            throw $e;
        }

        $this->ecrire('info', $debut, [
            'resultat' => 'ok',
            'modele_servi' => $tour->model,
            'tokens_entree' => $tour->usage->inputTokens,
            'tokens_sortie' => $tour->usage->outputTokens,
            'cout_usd' => $this->cout($tour->usage),
        ]);

        return $tour;
    }

    /** @param  array<string, mixed>  $champs */
    private function ecrire(string $gravite, int $debut, array $champs): void
    {
        Log::$gravite('llm.appel', [
            'fournisseur' => $this->fournisseur,
            'modele_demande' => $this->modeleDemande,
            'prompt' => $this->prompt->name.'@'.$this->prompt->version,
            ...$champs,
            'duree_ms' => (int) ((hrtime(true) - $debut) / 1_000_000),
        ]);
    }

    private function cout(Usage $usage): float
    {
        $prix = config("ia.prix.{$this->fournisseur}");

        return round(($usage->inputTokens * $prix['entree'] + $usage->outputTokens * $prix['sortie']) / 1_000_000, 6);
    }
}
