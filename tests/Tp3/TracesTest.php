<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Application\Prompt;
use App\Domain\Ports\AssistantTurn;
use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\Message;
use App\Domain\Ports\ToolCall;
use App\Domain\Ports\ToolCallingPort;
use App\Domain\Ports\Usage;
use App\Infrastructure\Llm\FakeLlmAdapter;
use App\Infrastructure\Llm\OllamaAdapter;
use App\Infrastructure\Llm\PanneLlm;
use App\Infrastructure\Llm\TracedLlm;
use App\Infrastructure\Prompts\PromptFiles;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Tp2\NoteFlowTestCase;

class TracesTest extends NoteFlowTestCase
{
    /** @var list<MessageLogged> */
    private array $lignes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::listen(MessageLogged::class, function (MessageLogged $ligne): void {
            $this->lignes[] = $ligne;
        });
    }

    /** @return list<array<string, mixed>> */
    private function lignes(string $message): array
    {
        return array_values(array_map(
            fn (MessageLogged $l): array => $l->context,
            array_filter($this->lignes, fn (MessageLogged $l): bool => $l->message === $message),
        ));
    }

    private function tracer(ToolCallingPort $llm): TracedLlm
    {
        $prompt = $this->app->make(PromptFiles::class)->load('note-agent', 'v1');

        return new TracedLlm($llm, $prompt, 'en-ligne', 'mistral-small-2603');
    }

    public function test_un_appel_reussi_laisse_une_ligne_avec_son_cout(): void
    {
        $tour = AssistantTurn::of('Secret de la réponse', [], 'mistral-small-2603', new Usage(3000, 400));

        $this->tracer(FakeLlmAdapter::scripted($tour))->next([Message::user('Secret de la question')], []);

        [$ligne] = $this->lignes('llm.appel');
        $this->assertSame('ok', $ligne['resultat']);
        $this->assertSame('note-agent@v1', $ligne['prompt']);
        $this->assertSame('mistral-small-2603', $ligne['modele_servi']);
        $this->assertSame([3000, 400], [$ligne['tokens_entree'], $ligne['tokens_sortie']]);
        $this->assertEqualsWithDelta(0.00069, $ligne['cout_usd'], 0.000001);
        $this->assertStringNotContainsString('Secret', json_encode($ligne));
    }

    public function test_un_echec_laisse_une_ligne_et_remonte(): void
    {
        $this->assertThrows(
            fn () => $this->tracer(PanneLlm::toujours(503))->next([Message::user('a')], []),
            LlmCallFailed::class,
        );

        [$ligne] = $this->lignes('llm.appel');
        $this->assertSame('echec', $ligne['resultat']);
        $this->assertStringContainsString('503', $ligne['erreur']);
    }

    public function test_chaque_outil_laisse_une_ligne_sans_ses_arguments(): void
    {
        $this->app->instance(ToolCallingPort::class, FakeLlmAdapter::scripted(
            AssistantTurn::toolCalls(new ToolCall('c1', 'chercher_notes', ['question' => 'PostgreSQL'])),
            AssistantTurn::text('Je ne sais pas.'),
        ));

        $this->actingAs($this->user('alice'))->post('/agent', ['question' => 'Question']);

        [$ligne] = $this->lignes('outil.appel');
        $this->assertSame('chercher_notes', $ligne['outil']);
        $this->assertArrayHasKey('duree_ms', $ligne);
        $this->assertStringNotContainsString('PostgreSQL', json_encode($ligne));
    }

    public function test_chaque_requete_a_son_identifiant(): void
    {
        $this->app->instance(ToolCallingPort::class, new FakeLlmAdapter);

        $this->actingAs($this->user('alice'))->post('/agent', ['question' => 'Question']);

        $this->assertNotEmpty(Context::get('request_id'));
    }

    public function test_les_adaptateurs_lisent_le_modele_servi_et_les_tokens(): void
    {
        Http::fake(['*' => Http::response([
            'model' => 'llama3.2:3b',
            'message' => ['content' => 'Bonjour'],
            'prompt_eval_count' => 120,
            'eval_count' => 8,
        ])]);

        $tour = (new OllamaAdapter('http://exemple.test', 'llama3.2:3b', 5))->next([Message::user('a')], []);

        $this->assertSame('llama3.2:3b', $tour->model);
        $this->assertSame([120, 8], [$tour->usage->inputTokens, $tour->usage->outputTokens]);
    }
}
