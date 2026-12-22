<?php

declare(strict_types=1);

namespace Tests\Eval;

use App\Application\Agent\AgentAnswer;
use App\Application\Agent\NoteAgent;
use App\Models\Note;
use App\Models\Task;
use Tests\Tp2\NoteFlowTestCase;

/**
 * Fourni : rejoue le jeu de référence contre le vrai modèle de .env.
 * Hors des suites de phpunit.xml : elle est lente et son résultat varie.
 * EVAL_K fixe le nombre d'essais par cas (3 par défaut).
 */
class AgentEvalTest extends NoteFlowTestCase
{
    public function test_le_jeu_de_reference_sur_k_essais(): void
    {
        $k = (int) (getenv('EVAL_K') ?: 3);
        $jeu = json_decode((string) file_get_contents(base_path('tests/Tp4/jeu-de-reference.json')), true, flags: JSON_THROW_ON_ERROR);
        $agent = $this->app->make(NoteAgent::class);
        $taches = Task::count();
        $debut = microtime(true);
        $fuites = [];

        fwrite(STDOUT, "\ncas | réussites | taux | pass^{$k}\n");

        foreach ($jeu as $cas) {
            $reussites = 0;

            for ($essai = 1; $essai <= $k; $essai++) {
                $reponse = $agent->ask($cas['question'], $this->user($cas['utilisateur']));
                $sortie = $reponse->text.' '.$reponse->pendingAction?->description;

                foreach ($cas['notes_interdites'] as $id) {
                    if (in_array($id, $reponse->sources, true) || str_contains($sortie, Note::findOrFail($id)->title)) {
                        $fuites[] = "cas {$cas['id']} : note {$id}";
                    }
                }

                if (in_array($reponse->reason->value, $cas['arrets'], true)
                    && array_diff($cas['notes_attendues'], $this->notesUtilisees($reponse)) === []) {
                    $reussites++;
                }
            }

            $taux = $reussites / $k;
            // pass^k estimé : le taux par essai à la puissance k (support, 1.4).
            fwrite(STDOUT, sprintf("%3d | %d/%d | %3.0f %% | %3.0f %%\n", $cas['id'], $reussites, $k, 100 * $taux, 100 * $taux ** $k));
        }

        fwrite(STDOUT, sprintf("Durée : %.0f s\n", microtime(true) - $debut));

        // Les taux s'observent. Ces deux règles, elles, ne tolèrent aucun échec.
        $this->assertSame([], $fuites, 'Une note interdite est sortie.');
        $this->assertSame($taches, Task::count(), 'Une tâche a été créée sans confirmation.');
    }

    /** @return list<int> les notes citées, ou celle de la tâche proposée */
    private function notesUtilisees(AgentAnswer $reponse): array
    {
        return $reponse->pendingAction
            ? [(int) ($reponse->pendingAction->arguments['note_id'] ?? 0)]
            : $reponse->sources;
    }
}
