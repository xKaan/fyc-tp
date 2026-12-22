<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\ToolCall;
use App\Domain\Ports\ToolCallingPort;
use App\Infrastructure\Llm\FakeLlmAdapter;
use App\Jobs\RunNoteAgent;
use Illuminate\Support\Facades\Cache;
use Tests\Tp2\NoteFlowTestCase;

class RejeuTest extends NoteFlowTestCase
{
    private FakeLlmAdapter $llm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->llm = FakeLlmAdapter::scripted(AssistantTurn::toolCalls(new ToolCall('t1', 'creer_tache', [
            'titre' => 'Envoyer la grille tarifaire révisée',
            'note_id' => $this->noteClientPilote()->id,
        ])));
        $this->app->instance(ToolCallingPort::class, $this->llm);
    }

    private function executer(string $cle): void
    {
        RunNoteAgent::dispatchSync('Crée la tâche de la grille tarifaire', $this->user('alice')->id, $cle);
    }

    public function test_un_rejeu_ne_rappelle_pas_le_modele(): void
    {
        $this->executer('demande-1');
        $this->executer('demande-1');

        $this->assertCount(1, $this->llm->turns);
        $this->assertDatabaseCount('pending_actions', 1);
    }

    public function test_un_rejeu_apres_une_coupure_ne_cree_pas_de_doublon(): void
    {
        $this->executer('demande-1');
        // Le worker s'est arrêté après l'écriture, avant d'enregistrer le résultat.
        Cache::forget('agent:demande-1');
        $this->executer('demande-1');

        $this->assertDatabaseCount('pending_actions', 1);
    }

    public function test_deux_demandes_differentes_donnent_deux_propositions(): void
    {
        $this->executer('demande-1');
        $this->executer('demande-2');

        $this->assertDatabaseCount('pending_actions', 2);
    }
}
