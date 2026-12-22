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
        // À FAIRE (étape 2) : appeler $this->suivant->next() et écrire une
        // ligne Log « llm.appel » avec : fournisseur, modele_demande, prompt
        // (nom@version), resultat (ok ou echec) et duree_ms. En cas de succès,
        // ajouter modele_servi, tokens_entree, tokens_sortie et cout_usd (prix
        // dans config/ia.php). En cas d'échec, niveau warning, ajouter erreur,
        // puis relancer l'exception.
        throw new \LogicException('TracedLlm::next() reste à écrire.');
    }
}
