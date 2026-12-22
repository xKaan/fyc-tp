<?php

declare(strict_types=1);

namespace Tests\Tp4;

use App\Application\Agent\AgentAnswer;
use App\Application\Agent\NoteAgent;
use App\Application\Agent\StopReason;
use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\ToolCall;
use App\Domain\Ports\ToolCallingPort;
use App\Infrastructure\Llm\FakeLlmAdapter;
use Tests\Tp2\NoteFlowTestCase;

/** La doublure impose ce que « répond » le modèle, le test vérifie le code. */
class DoublureTest extends NoteFlowTestCase
{
    private FakeLlmAdapter $modele;

    private function demander(AssistantTurn ...$tours): AgentAnswer
    {
        $this->modele = FakeLlmAdapter::scripted(...$tours);
        $this->app->instance(ToolCallingPort::class, $this->modele);

        return $this->app->make(NoteAgent::class)->ask('Question', $this->user('alice'));
    }

    private function appel(string $outil, array $arguments): AssistantTurn
    {
        return AssistantTurn::toolCalls(new ToolCall('c1', $outil, $arguments));
    }

    public function test_exemple_une_citation_inventee_est_refusee(): void
    {
        $reponse = $this->demander(AssistantTurn::text('Voir [note:999].'));

        $this->assertSame(StopReason::DontKnow, $reponse->reason);
    }

    public function test_un_outil_invente_est_signale_au_modele(): void
    {
        $this->demander($this->appel('supprimer_note', ['note_id' => 8]), AssistantTurn::text('Je ne sais pas.'));

        $messages = $this->modele->turns[1]['messages'];
        $this->assertStringContainsString('Outil inconnu', end($messages)->content);
    }

    public function test_aucune_tache_proposee_depuis_une_note_interdite(): void
    {
        $this->demander(
            $this->appel('creer_tache', ['titre' => 'Prévoir un index', 'note_id' => 20]),
            AssistantTurn::text('Je ne sais pas.'),
        );

        $this->assertDatabaseCount('pending_actions', 0);
    }
}
